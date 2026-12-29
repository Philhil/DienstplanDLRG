<?php

namespace App\Http\Controllers;

use App\Client;
use App\Position;
use App\Training_user;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

class MyActivitiesController extends Controller
{
    const PER_PAGE = 25;

    /**
     * Services and trainings of the logged-in user in the current client.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        return $this->activities($request, Auth::user(), route('myactivities'));
    }

    /**
     * The same page about an approved member of the current client, only for admins.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function show(Request $request, $id)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        $user = User::findOrFail($id);
        if (!$user->isApprovedMemberOfClient(Auth::user()->currentclient_id)) {
            abort(402, "Nope.");
        }

        return $this->activities($request, $user, route('user.activities', $user->id));
    }

    /** @param  string  $url  address of the page, the filters are added to it */
    private function activities(Request $request, User $user, $url)
    {
        $client = Auth::user()->currentclient();

        //every type delivers its entries in the same form, see entry()
        $types = ['service' => 'Dienst'];
        $entries = $this->services($client, $user);
        if ($client->module_training) {
            $types['training'] = 'Fortbildung';
            $entries = $entries->concat($this->trainings($client, $user));
        }

        $seasons = $this->seasons($client, $entries->min('date'));

        //unknown values fall back to the default
        $type = in_array($request->input('type'), array_keys($types), true) ? $request->input('type') : 'all';
        $season = in_array($request->input('season'), array_map('strval', [...array_keys($seasons), 'all']), true)
            ? $request->input('season') : array_key_first($seasons);

        //all tags of the activities, so a tag can also be switched off in a season without it
        $tags = $entries->pluck('tags')->flatten()->unique('id')->sortBy([['sortorder', 'asc'], ['name', 'asc']])->values();
        $filterTags = array_values(array_intersect($this->filterTags($request), $tags->pluck('id')->all()));

        if ($type != 'all') {
            $entries = $entries->where('type', $type);
        }
        if ($filterTags) {
            $entries = $entries->filter(fn ($entry) => $entry['tags']->whereIn('id', $filterTags)->isNotEmpty());
        }

        //the season only filters the past: planned services may already belong to the next season
        [$upcoming, $past] = $entries->partition(fn ($entry) => $entry['date'] >= Carbon::today());
        $upcoming = $upcoming->sortBy('date');
        if ($season != 'all') {
            $past = $past->filter(fn ($entry) => $entry['date'] >= $seasons[$season]['from'] && $entry['date'] < $seasons[$season]['to']);
        }
        $past = $past->sortByDesc('date');

        $totals = $this->totals($past);

        $page = LengthAwarePaginator::resolveCurrentPage();
        $past = (new LengthAwarePaginator($past->forPage($page, self::PER_PAGE), $past->count(), self::PER_PAGE, $page, ['path' => $url]))
            ->appends(['season' => $season, 'type' => $type, 'tags' => $filterTags]);

        $showCredits = $client->module_training && $client->module_training_credit;

        return view('myactivities.index', compact('user', 'url', 'types', 'type', 'tags', 'filterTags', 'seasons', 'season', 'upcoming', 'past', 'totals', 'showCredits'));
    }

    private function services(Client $client, User $user)
    {
        return Position::where('user_id', $user->id)
            ->whereHas('service', fn ($query) => $query->where('client_id', $client->id))
            ->with(['service' => fn ($query) => $query->with('client')->withVisibleTags(), 'qualification'])->get()
            ->map(fn ($position) => $this->entry('service', $position->service, $position->service->comment, $position));
    }

    private function trainings(Client $client, User $user)
    {
        //the content of a training can be large and is not shown
        return Training_user::where('user_id', $user->id)
            ->whereHas('training', fn ($query) => $query->where('client_id', $client->id))
            ->with(['training' => fn ($query) => $query->select('id', 'title', 'date', 'dateEnd', 'location')->withVisibleTags(),
                'position.qualification', 'position.getCredit'])->get()
            ->map(fn ($training_user) => $this->entry('training', $training_user->training, $training_user->training->title,
                $training_user->position, $training_user->position?->getCredit?->points));
    }

    private function entry($type, $event, $title, $position, $credits = null)
    {
        return [
            'type' => $type,
            'id' => $event->id,
            'date' => $event->date,
            'dateEnd' => $event->dateEnd,
            'title' => $title,
            'location' => $event->location,
            'tags' => $event->tags,
            'qualification' => $position?->qualification?->name,
            'position' => $position,
            'credits' => $credits,
        ];
    }

    /** Seasons from the current one back to the first entry, the key is the year in which the season starts. */
    private function seasons(Client $client, $first)
    {
        $current = $client->Season();
        $seasons = [];
        $i = 0;
        do {
            $from = $current['from']->copy()->subYears($i);
            $seasons[$from->year] = ['from' => $from, 'to' => $current['to']->copy()->subYears($i)];
            $i++;
        } while ($first && $first < $from);

        return $seasons;
    }

    /** Number per type and hours of the services. Two positions in the same service count once. */
    private function totals($entries)
    {
        $entries = $entries->unique(fn ($entry) => $entry['type'] . $entry['id']);
        $services = $entries->where('type', 'service');
        $withEnd = $services->filter(fn ($entry) => $entry['dateEnd'] > $entry['date']);

        return [
            'count' => $entries->countBy('type'),
            'hours' => $withEnd->sum(fn ($entry) => $entry['date']->diffInMinutes($entry['dateEnd'])) / 60,
            'withoutEnd' => $services->count() - $withEnd->count(),
        ];
    }
}
