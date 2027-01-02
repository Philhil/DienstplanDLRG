<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Numbers of a client for the page "Statistik". Every period is given as [$from, $to) without its end.
 * A participation is one person in one service: two positions in the same service count once.
 *
 * With $eventTags only services and trainings with one of these tags count, with $helperTags only what helpers with one
 * of these tags did. A required position belongs to nobody, so the demand and the quotas do not depend on $helperTags.
 */
class Statistic
{
    const MAX_SEASONS = 15;
    const WEEKS_AHEAD = 8;

    /** A qualification with enough helpers for the double demand has a reserve. */
    const RESERVE_FACTOR = 2;

    /** Below this quota of filled positions there is a problem even with enough helpers. */
    const GOOD_QUOTA = 0.9;

    /** Labels of the numbers: [name, unit, explanation] */
    const LABELS = [
        'services' => ['Dienste', '', null],
        'helpers' => ['Helfer im Einsatz', '', 'Personen mit mindestens einem Dienst'],
        'internal' => ['Interne Einsatzkräfte', '', 'Helfer im Einsatz mit der Herkunft intern, nach heutigem Stand'],
        'external' => ['Externe Einsatzkräfte', '', 'Helfer im Einsatz mit der Herkunft extern, nach heutigem Stand'],
        'unassigned' => ['Nicht zugeteilte Einsatzkräfte', '', 'Helfer im Einsatz, bei denen weder intern noch extern eingetragen ist'],
        'hours' => ['Helferstunden', '', 'Dauer der Dienste mal Anzahl der Helfer'],
        'per_helper' => ['Dienste je Helfer', 'decimal', 'Durchschnitt aller Helfer mit mindestens einem Dienst'],
        'quota' => ['Pflichtplätze besetzt', '%', null],
        'optional_quota' => ['Optionale Plätze besetzt', '%', null],
        'returning' => ['davon schon im Vorjahr dabei', '', 'Helfer im Einsatz, die auch in den 12 Monaten vor der Saison einen Dienst hatten'],
        'first_time' => ['davon zum ersten Mal dabei', '', 'Helfer im Einsatz, die vorher noch nie einen Dienst hatten'],
        'new_members' => ['Neue Einsatzkräfte', '', 'In diesem Zeitraum in die Gliederung aufgenommen und noch dabei'],
        'left_members' => ['Ausgeschiedene Einsatzkräfte', '', 'In diesem Zeitraum gesperrt, entfernt oder gelöscht und nicht zurückgekehrt, soweit das Änderungsprotokoll zurückreicht'],
        'trainings' => ['Fortbildungen', '', null],
        'training_participants' => ['Teilnahmen an Fortbildungen', '', null],
    ];

    private $client;
    private $eventTags;
    private $helperTags;
    private $departures;

    public function __construct(Client $client, array $eventTags = [], array $helperTags = [])
    {
        $this->client = $client;
        $this->eventTags = $eventTags;
        $this->helperTags = $helperTags;
    }

    /** @param  string  $unit  '%' for a quota between 0 and 1, 'decimal' for one decimal place */
    public static function format($value, $unit = '')
    {
        if ($value === null) {
            return '–';
        }

        return $unit == '%' ? number_format($value * 100, 0, ',', '.') . "\u{a0}%" : number_format($value, $unit == 'decimal' ? 1 : 0, ',', '.');
    }

    /** Tags the user may see and that are used for one of the types, see Tag::TAGGABLES. */
    public static function usedTags(array $types)
    {
        return Tag::selectable()->whereIn('id', DB::table('taggables')->whereIn('taggable_type', $types)->select('tag_id'))->get();
    }

    /** @return array  [year in which the season starts => ['from', 'to', 'label']], newest first, back to the first service */
    public function seasons()
    {
        $current = $this->client->Season();
        $first = $this->client->Services()->min('services.date');
        $seasons = [];
        for ($i = 0; $i < self::MAX_SEASONS; $i++) {
            $from = $current['from']->copy()->startOfDay()->subYears($i);
            $seasons[$from->year] = ['from' => $from, 'to' => $from->copy()->addYear(), 'label' => $this->seasonLabel($from)];
            if (!$first || $from <= $first) {
                break;
            }
        }

        return $seasons;
    }

    private function seasonLabel(Carbon $from)
    {
        return 'Saison ' . $from->year . ($from->dayOfYear == 1 ? '' : '/' . $from->copy()->addYear()->format('y'));
    }

    /** What was done in the period. */
    public function numbers(Carbon $from, Carbon $to)
    {
        $positions = $this->positions($from, $to)->selectRaw('coalesce(sum(positions.requiredposition = 1), 0) required')
            ->selectRaw('coalesce(sum(positions.requiredposition = 1 and positions.user_id is not null), 0) required_filled')
            ->selectRaw('coalesce(sum(positions.requiredposition = 0), 0) optional')
            ->selectRaw('coalesce(sum(positions.requiredposition = 0 and positions.user_id is not null), 0) optional_filled')->first();
        $participations = DB::query()->fromSub($this->participations($from, $to), 'participations')
            ->selectRaw('count(*) number, count(distinct id) services, count(distinct user_id) helpers, coalesce(sum(minutes), 0) minutes, count(distinct if(minutes is null, id, null)) without_end')->first();

        $numbers = [
            //of a group of helpers only the services in which it took part
            'services' => $this->helperTags ? (int) $participations->services : $this->services($from, $to)->count(),
            'helpers' => (int) $participations->helpers,
            ...$this->origins($from, $to),
            'hours' => $participations->minutes / 60,
            'without_end' => (int) $participations->without_end,
            'per_helper' => $participations->helpers ? $participations->number / $participations->helpers : null,
            'required' => (int) $positions->required,
            'required_filled' => (int) $positions->required_filled,
            'quota' => $this->quota($positions->required_filled, $positions->required),
            'optional' => (int) $positions->optional,
            'optional_filled' => (int) $positions->optional_filled,
            'optional_quota' => $this->quota($positions->optional_filled, $positions->optional),
            'new_members' => $this->ofHelpers(DB::table('client_user')->where('client_id', $this->client->id)->where('approved', true)
                ->where('created_at', '>=', $from)->where('created_at', '<', $to), 'client_user.user_id')->count(),
            'left_members' => $this->leftMembers($from, $to),
        ];

        if ($this->client->module_training) {
            $trainings = $this->tagged(DB::table('trainings'), 'training', 'trainings.id', $this->eventTags)->where('trainings.client_id', $this->client->id)
                ->where('trainings.date', '>=', $from)->where('trainings.date', '<', $to);
            $participants = $this->ofHelpers((clone $trainings)->join('training_users', 'training_users.training_id', '=', 'trainings.id'), 'training_users.user_id')
                ->selectRaw('count(distinct trainings.id) trainings, count(distinct trainings.id, training_users.user_id) participants')->first();
            $numbers['trainings'] = $this->helperTags ? $participants->trainings : $trainings->count();
            $numbers['training_participants'] = $participants->participants;
        }

        return $numbers;
    }

    /** Null if it is not known: before the history started, and for a group of helpers, because removed members have no tags any more. */
    private function leftMembers(Carbon $from, Carbon $to)
    {
        $start = ActivityLog::min('created_at');
        if ($this->helperTags || !$start || $to <= $start = Carbon::parse($start)) {
            return null;
        }
        $number = $this->departures()->filter(fn ($date) => $date >= $from && $date < $to)->count();

        //the history started within the period: nobody is not the same as none
        return $number == 0 && $from < $start ? null : $number;
    }

    /** When each member left the client: blocked, removed or deleted. Without those who came back and applicants who were never approved. */
    private function departures()
    {
        return $this->departures ??= ActivityLog::ofClient($this->client->id)->where('subject_type', 'user')
            ->whereIn('action', [ActivityLog::MEMBER_APPLIED, ActivityLog::MEMBER_DECLINED, ActivityLog::MEMBER_APPROVED, ActivityLog::MEMBER_BLOCKED,
                ActivityLog::MEMBER_UNBLOCKED, ActivityLog::MEMBER_REMOVED, ActivityLog::USER_DELETED])
            ->orderBy('id')->get(['subject_id', 'action', 'created_at'])->groupBy('subject_id')
            ->map(function ($entries) {
                [$left, $applicant] = [null, false];
                foreach ($entries as $entry) {
                    if (in_array($entry->action, [ActivityLog::MEMBER_APPLIED, ActivityLog::MEMBER_DECLINED])) {
                        $applicant = true;
                    } elseif (in_array($entry->action, [ActivityLog::MEMBER_APPROVED, ActivityLog::MEMBER_UNBLOCKED])) {
                        [$left, $applicant] = [null, false];
                    } elseif (!$applicant) {
                        $left ??= $entry->created_at;
                    }
                }

                return $left;
            })->filter();
    }

    /** Helpers of the period by their origin of today. Former members have none any more. */
    private function origins(Carbon $from, Carbon $to)
    {
        $types = $this->assignments($from, $to)->leftJoin('client_user', fn ($join) => $join->on('client_user.user_id', '=', 'positions.user_id')
            ->where('client_user.client_id', $this->client->id))->distinct()->select('positions.user_id', 'client_user.helperOriginType')->get()->countBy('helperOriginType');
        $counts = ['internal' => $types[Client_user::ORIGIN_INTERNAL] ?? 0, 'external' => $types[Client_user::ORIGIN_EXTERNAL] ?? 0];

        return $counts + ['unassigned' => $types->sum() - array_sum($counts)];
    }

    /** Helpers of the period who had already helped in the year before, and those who did it for the first time. */
    public function loyalty(Carbon $from, Carbon $to)
    {
        $ids = fn ($from, $to) => $this->participations($from, $to)->pluck('positions.user_id')->unique();
        $helpers = $ids($from, $to);
        //first time means at all, not only in services with the chosen tags
        $before = (new self($this->client, [], $this->helperTags))->assignments(null, $from)->distinct()->pluck('positions.user_id');

        return [
            'returning' => $before->isEmpty() ? null : $helpers->intersect($ids($from->copy()->subYear(), $from))->count(),
            'first_time' => $before->isEmpty() ? null : $helpers->diff($before)->count(),
        ];
    }

    /** Services and hours for each tag the user may see. A service with two tags counts for both. */
    public function tags(Carbon $from, Carbon $to)
    {
        $tagged = fn ($query) => $query->join('taggables', 'taggables.taggable_id', '=', 'services.id')->where('taggables.taggable_type', 'service');
        $services = $tagged($this->services($from, $to))->groupBy('taggables.tag_id')->selectRaw('taggables.tag_id, count(*) number')->pluck('number', 'tag_id');
        $participations = DB::query()->fromSub($tagged($this->participations($from, $to))->addSelect('taggables.tag_id'), 'participations')
            ->groupBy('tag_id')->selectRaw('tag_id, count(distinct user_id) helpers, coalesce(sum(minutes), 0) minutes')->get()->keyBy('tag_id');

        return Tag::selectable()->whereIn('id', $services->keys())->get()->map(fn ($tag) => (object) [
            'tag' => $tag,
            'services' => $services[$tag->id],
            'helpers' => $participations[$tag->id]->helpers ?? 0,
            'hours' => ($participations[$tag->id]->minutes ?? 0) / 60,
        ]);
    }

    /** What helpers with a tag did, only for admins. A helper with two tags counts for both. */
    public function helperTags(Carbon $from, Carbon $to)
    {
        $members = DB::table('client_user')->join('taggables', 'taggables.taggable_id', '=', 'client_user.id')->where('taggables.taggable_type', 'client_user')
            ->where('client_user.client_id', $this->client->id)->select('client_user.user_id', 'taggables.tag_id');
        $rows = DB::query()->fromSub($this->participations($from, $to), 'participations')->joinSub($members, 'members', 'members.user_id', '=', 'participations.user_id')
            ->groupBy('members.tag_id')->selectRaw('members.tag_id, count(distinct participations.id) services, count(distinct participations.user_id) helpers, coalesce(sum(minutes), 0) minutes')
            ->get()->keyBy('tag_id');

        return Tag::selectable()->whereIn('id', $rows->keys())->get()->map(fn ($tag) => (object) [
            'tag' => $tag,
            'services' => $rows[$tag->id]->services,
            'helpers' => $rows[$tag->id]->helpers,
            'hours' => $rows[$tag->id]->minutes / 60,
        ]);
    }

    /** Everything since the client uses the application. */
    public function total()
    {
        return [
            'active' => $this->activeHelpers()->count(),
            'services' => $this->client->Services()->where('services.date', '<', now())->count(),
            'trainings' => $this->client->module_training ? $this->client->Trainings()->where('trainings.date', '<', now())->count() : null,
            'news' => $this->client->News()->count(),
        ];
    }

    /** Services that are still to come in the period. */
    public function planned(Carbon $from, Carbon $to)
    {
        $from = $from->max(now());

        return [
            'services' => $this->services($from, $to)->count(),
            'open' => $this->positions($from, $to)->where('positions.requiredposition', true)->whereNull('positions.user_id')->count(),
        ];
    }

    /**
     * Demand and helpers for each qualification: demand of the last 12 months, helpers of today.
     *
     * @param  int  $target  services that one helper can do in a year
     */
    public function qualifications($target)
    {
        [$from, $to] = [now()->subYear(), now()];
        $positions = $this->positions($from, $to)->groupBy('positions.qualification_id')
            ->selectRaw('positions.qualification_id id, sum(positions.requiredposition = 1) required, sum(positions.requiredposition = 1 and positions.user_id is not null) filled')
            ->get()->keyBy('id');
        $assignments = $this->assignments($from, $to)->groupBy('positions.qualification_id', 'positions.user_id')
            ->selectRaw('positions.qualification_id, positions.user_id, count(*) number')->orderByDesc('number')->get()->groupBy('qualification_id');
        $open = $this->positions(now(), now()->addWeeks(self::WEEKS_AHEAD))->where('positions.requiredposition', true)->whereNull('positions.user_id')
            ->groupBy('positions.qualification_id')->selectRaw('positions.qualification_id, count(*) number')->pluck('number', 'qualification_id');
        //a position changed after the service says nothing about the time of the promise
        $promises = $this->assignments($from, $to)->whereColumn('positions.updated_at', '<=', 'services.date')
            ->selectRaw('positions.qualification_id, datediff(services.date, positions.updated_at) days')->get()->groupBy('qualification_id');

        return $this->client->Qualifications()->orderBy('qualifications.name')
            ->with(['users' => fn ($query) => $query->whereIn('users.id', $this->activeHelpers()->select('users.id'))->orderBy('users.name')])->get()
            ->map(function ($qualification) use ($positions, $assignments, $open, $promises, $target) {
                $required = (int) ($positions[$qualification->id]->required ?? 0);
                $assigned = $assignments[$qualification->id] ?? collect();
                $helpers = $qualification->users->unique('id');
                $needed = (int) ceil($required / $target);
                $quota = $this->quota($positions[$qualification->id]->filled ?? 0, $required);

                return (object) [
                    'name' => $qualification->name,
                    'required' => $required,
                    'quota' => $quota,
                    'helpers' => $helpers->count(),
                    'load' => $helpers->isEmpty() || !$required ? null : $required / $helpers->count(),
                    'needed' => $needed,
                    'missing' => max(0, $needed - $helpers->count()),
                    'assessment' => $this->assess($required, $quota, $helpers->count(), $needed),
                    'top' => $this->quota($assigned->take(3)->sum('number'), $assigned->sum('number')),
                    'assigned' => $assigned->count(),
                    'unused' => $helpers->whereNotIn('id', $assigned->pluck('user_id'))->values(),
                    'open' => $open[$qualification->id] ?? 0,
                    'promise' => isset($promises[$qualification->id]) ? $promises[$qualification->id]->median('days') : null,
                ];
            });
    }

    private function assess($required, $quota, $helpers, $needed)
    {
        if (!$required) {
            return 'none';
        }
        if ($helpers < $needed) {
            return 'train';
        }
        if ($quota < self::GOOD_QUOTA) {
            return 'motivate';
        }

        return $helpers >= $needed * self::RESERVE_FACTOR ? 'reserve' : 'fits';
    }

    /** Filled and open required positions of the last 12 months, the current one included. */
    public function months()
    {
        $first = now()->startOfMonth()->subMonths(11);
        $rows = $this->requiredBy("date_format(services.date, '%Y-%m')", $first);

        return collect(range(0, 11))->map(function ($i) use ($first, $rows) {
            $month = $first->copy()->addMonths($i);

            return $this->fillRate($month->isoFormat('MMM YY'), $rows[$month->format('Y-m')] ?? null);
        });
    }

    /** Filled and open required positions of the last 12 months for each day of the week. */
    public function weekdays()
    {
        $rows = $this->requiredBy('weekday(services.date)', now()->subYear());

        return collect(['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'])
            ->map(fn ($name, $day) => $this->fillRate($name, $rows[$day] ?? null))->filter(fn ($day) => $day->filled + $day->open > 0);
    }

    private function requiredBy($expression, Carbon $from)
    {
        return $this->positions($from, now())->where('positions.requiredposition', true)->groupByRaw($expression)
            ->selectRaw($expression . ' part, count(*) required, count(positions.user_id) filled')->get()->keyBy('part');
    }

    private function fillRate($name, $row)
    {
        $filled = (int) ($row->filled ?? 0);
        $required = (int) ($row->required ?? 0);

        return (object) ['name' => $name, 'filled' => $filled, 'open' => $required - $filled, 'quota' => $this->quota($filled, $required)];
    }

    /** Services of the next weeks in which required positions are open. */
    public function gaps()
    {
        $services = $this->client->Services()->withTags($this->eventTags)->where('services.date', '>=', now())->where('services.date', '<', now()->addWeeks(self::WEEKS_AHEAD))
            ->whereHas('positions', fn ($query) => $query->where('requiredposition', true)->whereNull('user_id'))
            ->with(['positions' => fn ($query) => $query->where('requiredposition', true)->whereNull('user_id')->withCount('candidatures')->with('qualification')])
            ->orderBy('services.date')->get();
        $holidays = Holiday::whereIn('user_id', $this->activeHelpers()->select('users.id'))
            ->where('to', '>=', today())->get();

        return $services->map(fn ($service) => (object) [
            'date' => $service->date,
            'title' => $service->comment ?: $service->location,
            'open' => $service->positions->countBy(fn ($position) => $position->qualification->name),
            'applied' => $service->positions->where('candidatures_count', '>', 0)->count(),
            'absent' => $holidays->filter(fn ($holiday) => $holiday->from <= $service->date->copy()->endOfDay() && $holiday->to >= $service->date->copy()->startOfDay())
                ->unique('user_id')->count(),
        ]);
    }

    /** Services and hours of every member and of former members who helped in the period. */
    public function helpers(Carbon $from, Carbon $to)
    {
        $totals = DB::query()->fromSub($this->participations($from, $to), 'participations')->groupBy('user_id')
            ->selectRaw('user_id, count(*) services, coalesce(sum(minutes), 0) / 60 hours')->get()->keyBy('user_id');
        $positions = $this->assignments($from, $to)->groupBy('positions.user_id', 'positions.qualification_id')
            ->selectRaw('positions.user_id, positions.qualification_id, count(*) number')->get()->groupBy('user_id');
        $members = $this->ofHelpers($this->client->user(), 'users.id')->pluck('users.id');
        //as in origins(): blocked members keep their origin
        $origins = DB::table('client_user')->where('client_id', $this->client->id)->pluck('helperOriginType', 'user_id');

        return User::whereIn('id', $members->merge($totals->keys())->unique())->orderBy('name')->orderBy('first_name')
            ->get(['id', 'name', 'first_name'])->map(fn ($user) => (object) [
                'name' => $user->name,
                'first_name' => $user->first_name,
                'origin' => Client_user::ORIGIN_LABELS[$origins[$user->id] ?? null] ?? 'nicht zugeteilt',
                'services' => $totals[$user->id]->services ?? 0,
                'hours' => $totals[$user->id]->hours ?? 0,
                'positions' => isset($positions[$user->id]) ? $positions[$user->id]->pluck('number', 'qualification_id') : collect(),
            ]);
    }

    private function quota($part, $all)
    {
        return $all > 0 ? $part / $all : null;
    }

    private function services(?Carbon $from, Carbon $to)
    {
        return $this->tagged(DB::table('services'), 'service', 'services.id', $this->eventTags)->where('services.client_id', $this->client->id)
            ->when($from, fn ($query) => $query->where('services.date', '>=', $from))->where('services.date', '<', $to);
    }

    private function positions(?Carbon $from, Carbon $to)
    {
        return $this->services($from, $to)->join('positions', 'positions.service_id', '=', 'services.id');
    }

    /** Positions with a helper. */
    private function assignments(?Carbon $from, Carbon $to)
    {
        return $this->ofHelpers($this->positions($from, $to)->whereNotNull('positions.user_id'), 'positions.user_id');
    }

    private function activeHelpers()
    {
        return $this->ofHelpers(User::activeInClient($this->client->id), 'users.id');
    }

    /** Only rows whose user has one of the chosen tags in this client. */
    private function ofHelpers($query, $column)
    {
        return $this->helperTags ? $query->whereIn($column, $this->tagged(DB::table('client_user'), 'client_user', 'client_user.id', $this->helperTags)
            ->where('client_user.client_id', $this->client->id)->select('client_user.user_id')) : $query;
    }

    private function tagged($query, $type, $column, array $tags)
    {
        return $tags ? $query->whereIn($column, DB::table('taggables')->where('taggable_type', $type)->whereIn('tag_id', $tags)->select('taggable_id')) : $query;
    }

    /** minutes is null if the end of the service is missing */
    private function participations(Carbon $from, Carbon $to)
    {
        return $this->assignments($from, $to)->distinct()->select('services.id', 'positions.user_id')
            ->selectRaw('if(services.dateEnd > services.date, timestampdiff(minute, services.date, services.dateEnd), null) minutes');
    }
}
