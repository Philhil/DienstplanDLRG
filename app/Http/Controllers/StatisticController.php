<?php

namespace App\Http\Controllers;

use App\Statistic;
use App\Tag;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StatisticController extends Controller
{
    /** Parts of the page, each one answers one question. */
    const VIEWS = [
        'overview' => ['Überblick', 'Was haben wir geleistet?'],
        'seasons' => ['Saisonvergleich', 'Wie entwickeln wir uns?'],
        'staff' => ['Personal und Ausbildung', 'Wo fehlen Helfer, wo gibt es Reserven?'],
        'helpers' => ['Helfer', 'Wer hat wie viel gemacht?'],
    ];

    /** Seasons next to each other in the comparison. */
    const COMPARED_SEASONS = 5;

    /** Services a helper can do in a year, if nothing else is entered. */
    const DEFAULT_TARGET = 10;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        if(!Auth::user()->isAdmin() && !Auth::user()->isStatisticEditor()) {
            abort(402, "Nope.");
        }

        $client = Auth::user()->currentclient();
        $tagFilters = $this->tagFilters($request);
        $statistic = new Statistic($client, ...array_column($tagFilters, 'chosen'));
        $seasons = $statistic->seasons();
        $view = is_string($request->input('view')) && isset(self::VIEWS[$request->input('view')]) ? $request->input('view') : 'overview';
        $period = $this->period($request, $seasons);

        $data = match ($view) {
            'overview' => $this->overview($statistic, $period),
            'seasons' => $this->seasons($request, $statistic, $seasons),
            'staff' => $this->staff($request, $statistic),
            'helpers' => [
                'helpers' => $statistic->helpers($period['from'], $period['until']),
                'qualifications' => $client->Qualifications()->orderBy('qualifications.short')->get(),
            ],
        };

        //what the links to the other parts of the page keep
        $query = array_filter(['view' => $view] + ($period['season'] ? ['season' => $period['season']] : $request->only('from', 'to'))
            + array_map(fn ($filter) => $filter['chosen'], $tagFilters));

        return view('statistic.' . $view, $data + compact('client', 'view', 'seasons', 'period', 'tagFilters', 'query') + ['views' => self::VIEWS]);
    }

    /**
     * Tags by which the numbers can be filtered, only those in use. Tags of other users are only for admins.
     *
     * @return array  [name in the URL => ['label', 'tags', 'chosen' => ids]]
     */
    private function tagFilters(Request $request)
    {
        $filters = [
            'tags' => ['label' => 'Dienste und Fortbildungen mit Tag', 'tags' => Statistic::usedTags(['service', 'training'])],
            'helper_tags' => ['label' => 'Helfer mit Tag', 'tags' => Auth::user()->isAdmin() ? Statistic::usedTags(['client_user']) : collect()],
        ];
        foreach ($filters as $name => $filter) {
            $filters[$name]['chosen'] = array_values(array_intersect($filter['tags']->pluck('id')->all(), Tag::ids($request->input($name))));
        }

        return $filters;
    }

    /**
     * The chosen season or free period, unknown values fall back to the current season.
     * Only the past counts: 'until' is the end or, if that is still to come, now.
     */
    private function period(Request $request, array $seasons)
    {
        $from = $this->date($request->input('from'));
        $last = $this->date($request->input('to'));
        if ($from && $last && $from <= $last) {
            $period = ['season' => null, 'from' => $from, 'to' => $last->copy()->addDay(), 'label' => 'Zeitraum ' . $from->format('d.m.Y') . ' bis ' . $last->format('d.m.Y')];
        } else {
            $season = is_scalar($request->input('season')) && isset($seasons[$request->input('season')]) ? (int) $request->input('season') : array_key_first($seasons);
            $period = ['season' => $season] + $seasons[$season];
        }

        return $period + ['until' => $period['to']->copy()->min(now()), 'running' => $period['to']->isFuture()];
    }

    /** Null if it is not a real date like 31.12.2026 */
    private function date($input)
    {
        return is_string($input) && preg_match('/^(\d{2})\.(\d{2})\.((?:19|20|21)\d{2})$/D', $input, $parts) && checkdate($parts[2], $parts[1], $parts[3])
            ? Carbon::create($parts[3], $parts[2], $parts[1]) : null;
    }

    private function overview(Statistic $statistic, array $period)
    {
        //the same days one year earlier, so a running season is not compared with a whole one
        $previous = $statistic->numbers($period['from']->copy()->subYear(), $period['until']->copy()->subYear());

        return [
            'numbers' => $statistic->numbers($period['from'], $period['until']),
            'previous' => $previous['services'] > 0 ? $previous : null,
            'planned' => $period['running'] ? $statistic->planned($period['from'], $period['to']) : null,
            'eventTags' => $statistic->tags($period['from'], $period['until']),
            'helperTags' => Auth::user()->isAdmin() ? $statistic->helperTags($period['from'], $period['until']) : collect(),
            'total' => $statistic->total(),
        ];
    }

    /** Change against the previous year: percent, for quotas percentage points. Null if there is nothing to compare. */
    public static function change($now, $before, $unit)
    {
        if ($now === null || $before === null || ($unit != '%' && $before == 0)) {
            return null;
        }
        $change = (int) round($unit == '%' ? ($now - $before) * 100 : ($now / $before - 1) * 100);

        return ($change > 0 ? '▲ +' : ($change < 0 ? '▼ −' : '= ')) . abs($change) . ($unit == '%' ? ' Prozentpunkte' : ' %');
    }

    private function seasons(Request $request, Statistic $statistic, array $seasons)
    {
        $sameDay = $request->boolean('same_day');
        $compared = [];
        foreach (array_reverse(array_slice($seasons, 0, self::COMPARED_SEASONS, true), true) as $year => $season) {
            $yearsAgo = array_key_first($seasons) - $year;
            $until = $sameDay ? now()->subYears($yearsAgo) : $season['to']->copy()->min(now());
            $compared[] = $statistic->numbers($season['from'], $until) + $statistic->loyalty($season['from'], $until)
                + ['label' => $season['label'], 'running' => $yearsAgo == 0];
        }

        return compact('compared', 'sameDay');
    }

    private function staff(Request $request, Statistic $statistic)
    {
        $target = filter_var($request->input('target'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]) ?: self::DEFAULT_TARGET;

        return [
            'target' => $target,
            'staff' => $statistic->qualifications($target),
            'months' => $statistic->months(),
            'weekdays' => $statistic->weekdays(),
            'gaps' => $statistic->gaps(),
        ];
    }
}
