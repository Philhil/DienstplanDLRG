<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recommends a status for the helpers of a client from what they took part in (#167).
 * Only a recommendation: the status is never changed automatically.
 */
class HelperRecommendation
{
    /** From this number of participations in a season on somebody is "aktiv", below "gelegentlich aktiv". */
    const ACTIVE_FROM = 3;

    /** In the first months of a season also the last one counts, otherwise nobody would be active in January. */
    const SEASON_START_MONTHS = 6;

    /** A new status is not questioned right away, the admin had a reason for it. */
    const QUIET_DAYS = 90;

    private $client;
    private $from;
    private $previousFrom;
    private $participations;

    public function __construct(Client $client)
    {
        $this->client = $client;
        $this->from = $client->Season()['from']->copy()->startOfDay();
        $this->previousFrom = $this->from->copy()->subYear();
    }

    /**
     * What counts as participation: name for one and for several, and a query with user_id, id and the date to compare.
     * The incidents (#154) only have to be added here, they are the most important sign of an active helper.
     */
    private function sources()
    {
        $sources = ['service' => [
            'labels' => ['Dienst', 'Dienste'],
            'date' => 'services.date',
            'query' => DB::table('positions')->join('services', 'services.id', '=', 'positions.service_id')
                ->where('services.client_id', $this->client->id)->whereNotNull('positions.user_id')
                ->select('positions.user_id', 'services.id', 'services.date'),
        ]];

        if ($this->client->module_training) {
            $sources['training'] = [
                'labels' => ['Fortbildung', 'Fortbildungen'],
                'date' => 'trainings.date',
                'query' => DB::table('training_users')->join('trainings', 'trainings.id', '=', 'training_users.training_id')
                    ->where('trainings.client_id', $this->client->id)
                    ->select('training_users.user_id', 'trainings.id', 'trainings.date'),
            ];
        }

        return $sources;
    }

    /** For the explanation, e.g. "Dienste, Fortbildungen" */
    public function sourceNames()
    {
        return implode(', ', array_map(fn ($source) => $source['labels'][1], $this->sources()));
    }

    /** [user_id => [season => [type => number]]] of the current and the previous season, only the past. */
    private function participations()
    {
        if ($this->participations === null) {
            $this->participations = [];
            foreach ($this->sources() as $type => $source) {
                //two positions in the same service count once
                $rows = $source['query']->where($source['date'], '>=', $this->previousFrom)->where($source['date'], '<', Carbon::now())->distinct()->get();
                foreach ($rows as $row) {
                    $season = $row->date >= $this->from->toDateTimeString() ? 'current' : 'previous';
                    $this->participations[$row->user_id][$season][$type] = ($this->participations[$row->user_id][$season][$type] ?? 0) + 1;
                }
            }
        }

        return $this->participations;
    }

    /** Without data of the previous season nobody can be missing for more than a season. */
    private function hasPreviousSeason()
    {
        return collect($this->participations())->contains(fn ($seasons) => isset($seasons['previous']));
    }

    /**
     * @param  \Illuminate\Support\Collection  $memberships  Client_user of this client
     * @return \Illuminate\Support\Collection  [user_id => object with status and reason], only where the status should change
     */
    public function for($memberships)
    {
        $participations = $this->participations();
        $hasPreviousSeason = $this->hasPreviousSeason();
        $isSeasonStart = Carbon::now() < $this->from->copy()->addMonths(self::SEASON_START_MONTHS);
        $recentlyChanged = ActivityLog::ofClient($this->client->id)->where('action', ActivityLog::HELPER_STATUS)
            ->where('created_at', '>=', Carbon::now()->subDays(self::QUIET_DAYS))->pluck('subject_id')->flip();

        return $memberships->mapWithKeys(function ($membership) use ($participations, $hasPreviousSeason, $isSeasonStart, $recentlyChanged) {
            //new members have not had a whole season yet; the oldest memberships were taken over without a date
            if ($recentlyChanged->has($membership->user_id) || ($membership->created_at && $membership->created_at >= $this->from)) {
                return [];
            }

            $current = $participations[$membership->user_id]['current'] ?? [];
            $previous = $participations[$membership->user_id]['previous'] ?? [];
            $usePrevious = $isSeasonStart && array_sum($previous) > array_sum($current);
            $counts = $usePrevious ? $previous : $current;
            $count = array_sum($counts);

            if ($count >= self::ACTIVE_FROM) {
                $status = Client_user::STATUS_GREEN;
            } elseif ($count > 0) {
                $status = Client_user::STATUS_YELLOW;
            } elseif (!$previous && $hasPreviousSeason && (!$membership->created_at || $membership->created_at < $this->previousFrom)) {
                $status = Client_user::STATUS_RED;
            } else {
                return []; //was there in the last season, too early to say
            }

            if ($status === $membership->activityStatus || $this->isDismissed($membership, $status)) {
                return [];
            }

            return [$membership->user_id => (object) [
                'status' => $status,
                'reason' => $count > 0
                    ? $this->countText($counts) . ($usePrevious ? ' in der letzten Saison' : ' in dieser Saison')
                    : 'Keine Teilnahme seit ' . $this->previousFrom->format('d.m.Y'),
            ]];
        });
    }

    /** Declined stays declined until another status is recommended, the status changes or a new season starts. */
    private function isDismissed(Client_user $membership, $status)
    {
        return $membership->dismissedStatus === $status && $membership->dismissedSeason === $this->from->toDateString();
    }

    /** Declines the recommended status and records it. Call it inside of a transaction. */
    public function dismiss(Client_user $membership, $recommendation, User $dismissedBy)
    {
        $membership->dismissedStatus = $recommendation->status;
        $membership->dismissedSeason = $this->from->toDateString();
        $membership->save();
        ActivityLog::record(ActivityLog::HELPER_DISMISSED, $membership->client_id, $membership->user,
            ['recommendation' => ['old' => null, 'new' => Client_user::STATUS_LABELS[$recommendation->status]]], $recommendation->reason, $dismissedBy);
    }

    private function countText(array $counts)
    {
        return collect($this->sources())->filter(fn ($source, $type) => !empty($counts[$type]))
            ->map(fn ($source, $type) => $counts[$type] . ' ' . $source['labels'][$counts[$type] == 1 ? 0 : 1])->join(', ', ' und ');
    }
}
