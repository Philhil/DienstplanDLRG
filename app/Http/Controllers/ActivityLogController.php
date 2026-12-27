<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ActivityLogController extends Controller
{
    /**
     * Änderungsprotokoll der aktuellen Gliederung.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        $filter = $request->validate([
            'action' => ['nullable', Rule::in(array_keys(ActivityLog::ACTION_LABELS))],
            'person' => ['nullable', 'integer'],
        ]);
        $filter += ['action' => null, 'person' => null];

        $client = Auth::user()->currentclient();
        $query = ActivityLog::ofClient($client->id)->with(['actor', 'subjectUser'])->newestFirst();
        if (!empty($filter['action'])) {
            $query->where('action', $filter['action']);
        }
        if (!empty($filter['person'])) {
            $query->aboutUser($filter['person']);
        }
        $entries = $query->paginate(30)->withQueryString();

        //everybody with an entry, also deleted persons, with the latest name
        $latest = ActivityLog::ofClient($client->id)->where('subject_type', 'user')->groupBy('subject_id')->selectRaw('max(id)');
        $persons = ActivityLog::whereIn('id', $latest)->orderBy('subject_label')->pluck('subject_label', 'subject_id');

        return view('activitylog.index', compact('client', 'filter', 'entries', 'persons'));
    }
}
