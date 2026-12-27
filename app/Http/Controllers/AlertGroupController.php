<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\AlertGroup;
use App\Client;
use App\Client_user;
use App\Http\Controllers\Concerns\ManagesGroupMembers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AlertGroupController extends Controller
{
    use ManagesGroupMembers;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (!Auth::user()->isAdmin() && !Auth::user()->isSuperAdmin()) {
                abort(402, "Nope.");
            }

            return $next($request);
        });
    }

    /**
     * Übersicht der Alarmgruppen der aktuellen Gliederung.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $alertgroups = $this->client()->alertGroups()->withCount([
            'members as green_count' => $this->statusFilter(Client_user::STATUS_GREEN),
            'members as yellow_count' => $this->statusFilter(Client_user::STATUS_YELLOW),
            'members as red_count' => $this->statusFilter(Client_user::STATUS_RED),
        ])->get();

        return view('alertgroup.index', compact('alertgroups'));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $alertgroup = new AlertGroup();

        return view('alertgroup.form', compact('alertgroup'));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $alertgroup = $this->client()->alertGroups()->create($this->validated($request));

        Session::flash('successmessage', 'Alarmgruppe angelegt');
        return redirect(route('alertgroup.show', $alertgroup->id));
    }

    /**
     * Mitglieder der Gruppe und weitere Personen, die hinzugefügt werden können.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        $alertgroup = $this->findGroup($id);
        $qualifications = $this->client()->Qualifications()->get();

        return view('alertgroup.show', compact('alertgroup', 'qualifications') + $this->memberViewData($request, $alertgroup));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $alertgroup = $this->findGroup($id);

        return view('alertgroup.form', compact('alertgroup'));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $alertgroup = $this->findGroup($id);
        $alertgroup->update($this->validated($request, $alertgroup));

        Session::flash('successmessage', 'Alarmgruppe gespeichert');
        return redirect(route('alertgroup.index'));
    }

    /**
     * Fügt Personen hinzu. Bestehende Mitglieder bleiben unverändert.
     *
     * @return \Illuminate\Http\Response
     */
    public function addMembers(Request $request, $id)
    {
        $alertgroup = $this->findGroup($id);
        $added = $this->attachMembers($request, $alertgroup, ActivityLog::ALERTGROUP_ASSIGNED, 'alertgroup', $alertgroup->short_code);

        Session::flash('successmessage', $added . ' Person(en) hinzugefügt');
        return redirect(route('alertgroup.show', $alertgroup->id));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function removeMembers(Request $request, $id)
    {
        $alertgroup = $this->findGroup($id);
        $removed = $this->detachMembers($request, $alertgroup, ActivityLog::ALERTGROUP_REMOVED, 'alertgroup', $alertgroup->short_code);

        Session::flash('successmessage', $removed . ' Person(en) entfernt');
        return redirect(route('alertgroup.show', $alertgroup->id));
    }

    /**
     * CSV-Export für den manuellen Import in Handyalarm: aktive Mitglieder, optional inklusive der gelegentlich aktiven.
     * Nicht aktive werden nie exportiert.
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function export(Request $request, $id)
    {
        $alertgroup = $this->findGroup($id);
        if (!$alertgroup->is_active) {
            abort(402, "Nope.");
        }

        $data = $request->validate(['include_yellow' => ['nullable', 'boolean']]);
        $statuses = !empty($data['include_yellow']) ? Client_user::AVAILABLE_STATUSES : [Client_user::STATUS_GREEN];
        $members = $alertgroup->members()->whereIn('client_user.activityStatus', $statuses)->with('user')->get();
        if ($members->isEmpty()) {
            return redirect(route('alertgroup.show', $alertgroup->id))
                ->withErrors(['export' => 'Kein Mitglied hat den gewählten Status, es wurde nichts exportiert.']);
        }

        $rows = $this->sortByName($members)->map(function ($member) {
            return $this->exportRow($member);
        });
        ActivityLog::record(ActivityLog::ALERTGROUP_EXPORT, $alertgroup->client_id, $this->client(), ['export' => [
            'old' => null,
            'new' => $alertgroup->short_code . ', CSV ' . (!empty($data['include_yellow']) ? 'aktiv + gelegentlich aktiv' : 'nur aktiv')
                . ', ' . $rows->count() . ' Person(en)',
        ]]);
        $filename = 'alarmgruppe_' . (Str::slug($alertgroup->short_code) ?: $alertgroup->id)
            . '_' . Carbon::now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); //BOM, damit Excel UTF-8 erkennt
            fputcsv($out, array_keys($rows->first()), ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map([$this, 'escapeFormula'], $row), ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Spalten des Exports (Überschrift => Wert).
     */
    private function exportRow(Client_user $member)
    {
        return [
            'nachname' => $member->user->name,
            'vorname' => $member->user->first_name,
        ];
    }

    /**
     * Verhindert, dass Excel Benutzereingaben als Formel ausführt.
     */
    private function escapeFormula($value)
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'" . $value : $value;
    }

    private function statusFilter($status)
    {
        return function ($query) use ($status) {
            $query->where('client_user.activityStatus', '=', $status);
        };
    }

    private function client()
    {
        return Client::findOrFail(Auth::user()->currentclient_id);
    }

    private function findGroup($id)
    {
        $alertgroup = AlertGroup::findOrFail($id);

        //check if group is of own client
        if ($alertgroup->client_id != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }

        return $alertgroup;
    }

    private function validated(Request $request, ?AlertGroup $alertgroup = null)
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191', $this->uniqueInClient('name', $alertgroup)],
            'short_code' => ['required', 'string', 'max:20', $this->uniqueInClient('short_code', $alertgroup)],
            'description' => ['nullable', 'string', 'max:191'],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.required' => 'Bitte einen Namen angeben.',
            'name.unique' => 'Es gibt bereits eine Alarmgruppe mit diesem Namen.',
            'short_code.required' => 'Bitte ein Kürzel angeben.',
            'short_code.unique' => 'Es gibt bereits eine Alarmgruppe mit diesem Kürzel.',
            'max' => 'Der Text darf höchstens :max Zeichen lang sein.',
        ]);
    }

    private function uniqueInClient($column, $alertgroup)
    {
        return Rule::unique('alert_groups', $column)
            ->where('client_id', Auth::user()->currentclient_id)->ignore($alertgroup);
    }
}
