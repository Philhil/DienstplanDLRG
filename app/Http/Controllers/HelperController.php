<?php

namespace App\Http\Controllers;

use App\Client_user;
use App\HelperLog;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class HelperController extends Controller
{
    const EXPORT_SCHEMA_VERSION = 1;

    //Filterwert für Helfer ohne erfasste Herkunft
    const ORIGIN_FILTER_UNKNOWN = 'unknown';

    /**
     * Helferliste: Auswertung der Helfer der aktuellen Gliederung.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $this->abortIfNoAdmin();

        $client = Auth::user()->currentclient();
        $origin_names = Client_user::originNames($client->id);
        $filter = $request->validate([
            'origin_type' => ['nullable', Rule::in($this->originTypeFilters())],
            'origin' => ['nullable', 'string', 'max:191'],
        ]);
        $filter += ['origin_type' => null, 'origin' => null];

        $helpers = $this->helperQuery($filter)->get()->map(function ($user) use ($client) {
            return (object) [
                'membership' => $user->clientUserOf($client->id),
                'qualification_ids' => $user->qualifications->pluck('id')->all(),
            ];
        });

        $status_counts = $this->countByStatus($helpers);

        //Rot zählt in keiner der folgenden Kennzahlen
        $available = $helpers->filter(function ($helper) {
            return $helper->membership->isAvailable();
        });

        $origin_type_counts = [
            Client_user::ORIGIN_INTERNAL => $available->where('membership.helperOriginType', Client_user::ORIGIN_INTERNAL)->count(),
            Client_user::ORIGIN_EXTERNAL => $available->where('membership.helperOriginType', Client_user::ORIGIN_EXTERNAL)->count(),
            self::ORIGIN_FILTER_UNKNOWN => $available->whereNull('membership.helperOriginType')->count(),
        ];

        $qualifications = $client->Qualifications()->get()->map(function ($qualification) use ($available) {
            $qualified = $available->filter(function ($helper) use ($qualification) {
                return in_array($qualification->id, $helper->qualification_ids);
            });

            return (object) [
                'name' => $qualification->name,
                'counts' => $this->countByStatus($qualified),
                'total' => $qualified->count(),
                'external' => $qualified->where('membership.helperOriginType', Client_user::ORIGIN_EXTERNAL)->count(),
            ];
        });

        $origins = $available->groupBy(function ($helper) {
            return $helper->membership->helperOriginName . '|' . $helper->membership->helperOriginType;
        })->map(function ($group) {
            $membership = $group->first()->membership;

            return (object) [
                'name' => $membership->helperOriginName ?? Client_user::ORIGIN_UNKNOWN_LABEL,
                'external' => $membership->helperOriginType === Client_user::ORIGIN_EXTERNAL,
                'counts' => $this->countByStatus($group),
                'total' => $group->count(),
            ];
        })->sortBy('name');

        $last_export = HelperLog::where(['client_id' => $client->id, 'type' => HelperLog::TYPE_EXPORT])
            ->with('changedBy')->latest()->latest('id')->first();

        return view('helper.index', compact('client', 'filter', 'origin_names', 'status_counts',
            'origin_type_counts', 'qualifications', 'origins', 'last_export'));
    }

    /**
     * CSV-Export der aktiven Helfer (Grün), optional inklusive Reserve (Gelb).
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function export(Request $request)
    {
        $this->abortIfNoAdmin();

        $client = Auth::user()->currentclient();
        $filter = $request->validate([
            'include_yellow' => ['nullable', 'boolean'],
            'qualification_id' => ['nullable', Rule::exists('qualifications', 'id')->where('client_id', $client->id)],
            'origin_type' => ['nullable', Rule::in($this->originTypeFilters())],
            'origin' => ['nullable', 'string', 'max:191'],
        ]);

        $statuses = !empty($filter['include_yellow']) ? Client_user::AVAILABLE_STATUSES : [Client_user::STATUS_GREEN];
        $users = $this->helperQuery($filter)->approvedInClient($client->id, $statuses)->get();

        $rows = $users->map(function ($user) use ($client) {
            $membership = $user->clientUserOf($client->id);

            return [
                self::EXPORT_SCHEMA_VERSION,
                $client->name,
                $user->name,
                $user->first_name,
                $user->mobilenumber,
                $membership->activityStatus,
                $membership->helperOriginType === null ? '' : $membership->originTypeLabel(),
                $membership->helperOriginName,
                $user->qualifications->pluck('short')->implode('|'),
            ];
        });

        HelperLog::create([
            'client_id' => $client->id,
            'changed_by' => Auth::user()->id,
            'type' => HelperLog::TYPE_EXPORT,
            'new_value' => $this->describeExport($client, $filter, $rows->count()),
        ]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); //BOM, damit Excel UTF-8 erkennt
            $this->writeCsvRow($out, [
                'schema_version', 'einsatz_gliederung', 'nachname', 'vorname', 'mobilnummer', 'aktivstatus_ampel',
                'herkunftstyp', 'herkunft_gliederung', 'qualifikationen',
            ]);
            foreach ($rows as $row) {
                $this->writeCsvRow($out, $row);
            }
            fclose($out);
        }, 'helferliste_' . (!empty($filter['include_yellow']) ? 'gruen_gelb' : 'gruen') . '_' . Carbon::now()->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Setzt den Status für eine oder mehrere Personen.
     *
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Request $request)
    {
        $this->abortIfNoAdmin();

        $data = $request->validate([
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['integer', 'distinct'],
            'activityStatus' => ['required', Rule::in(array_keys(Client_user::STATUS_LABELS))],
            'reason' => ['required', 'string', 'max:191'],
        ], $this->messages());

        $changed = DB::transaction(function () use ($data) {
            $memberships = Client_user::where('client_id', Auth::user()->currentclient_id)
                ->whereIn('user_id', $data['user_ids'])->lockForUpdate()->get();

            //Alle Personen müssen zur aktuellen Gliederung gehören
            if ($memberships->pluck('user_id')->unique()->count() !== count($data['user_ids'])) {
                abort(402, "Nope.");
            }

            return $memberships->filter(function ($membership) use ($data) {
                return $membership->changeStatus($data['activityStatus'], $data['reason'], Auth::user());
            })->count();
        });

        Session::flash('successmessage', 'Status bei ' . $changed . ' Person(en) geändert');
        return redirect(route('user.index'));
    }

    /**
     * Speichert Status und Herkunft einer Person.
     *
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $userid)
    {
        $this->abortIfNoAdmin();

        DB::transaction(function () use ($request, $userid) {
            $membership = Client_user::where(['client_id' => Auth::user()->currentclient_id, 'user_id' => $userid])
                ->lockForUpdate()->first();

            if (empty($membership)) {
                abort(402, "Nope.");
            }

            $data = $request->validate([
                'activityStatus' => ['required', Rule::in(array_keys(Client_user::STATUS_LABELS))],
                'reason' => [
                    Rule::requiredIf($request->input('activityStatus') !== $membership->activityStatus),
                    'nullable', 'string', 'max:191',
                ],
                'helperOriginType' => ['required', Rule::in(array_keys(Client_user::ORIGIN_LABELS))],
                //Anführungszeichen und spitze Klammern zerstören den Spaltenfilter der Benutzerliste
                'helperOriginName' => ['required', 'string', 'max:191', 'not_regex:/["<>]/'],
                'helperOriginContact' => ['nullable', 'string', 'max:191'],
            ], $this->messages());

            $membership->changeStatus($data['activityStatus'], $data['reason'] ?? null, Auth::user());
            $membership->changeOrigin($data['helperOriginType'], $data['helperOriginName'],
                $data['helperOriginContact'] ?? null, $data['reason'] ?? null, Auth::user());
        });

        Session::flash('successmessage', 'Einsatzstatus und Herkunft gespeichert');
        return redirect(route('user.edit', $userid));
    }

    private function abortIfNoAdmin()
    {
        if (!Auth::user()->isAdmin() && !Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }
    }

    private function originTypeFilters()
    {
        return array_merge(array_keys(Client_user::ORIGIN_LABELS), [self::ORIGIN_FILTER_UNKNOWN]);
    }

    /**
     * Freigegebene Helfer der aktuellen Gliederung, eingeschränkt durch die Filter der Helferliste.
     */
    private function helperQuery($filter)
    {
        $clientId = Auth::user()->currentclient_id;
        $query = User::approvedInClient($clientId)
            ->with(['client_user', 'qualifications'])
            ->orderBy('users.name')->orderBy('users.first_name');

        if (!empty($filter['qualification_id'])) {
            $query->whereHas('qualifications', function ($query) use ($filter) {
                $query->where('qualifications.id', '=', $filter['qualification_id']);
            });
        }

        if (!empty($filter['origin_type']) || !empty($filter['origin'])) {
            $query->whereHas('client_user', function ($query) use ($filter, $clientId) {
                $query->where('client_user.client_id', '=', $clientId);

                if (!empty($filter['origin_type'])) {
                    $filter['origin_type'] === self::ORIGIN_FILTER_UNKNOWN
                        ? $query->whereNull('client_user.helperOriginType')
                        : $query->where('client_user.helperOriginType', '=', $filter['origin_type']);
                }
                if (!empty($filter['origin'])) {
                    $query->where('client_user.helperOriginName', '=', $filter['origin']);
                }
            });
        }

        return $query;
    }

    private function countByStatus($helpers)
    {
        $counts = array_fill_keys(array_keys(Client_user::STATUS_LABELS), 0);
        foreach ($helpers as $helper) {
            $counts[$helper->membership->activityStatus]++;
        }
        return $counts;
    }

    private function describeExport($client, $filter, $count)
    {
        $parts = ['CSV ' . (!empty($filter['include_yellow']) ? 'Grün + Gelb' : 'nur Grün'), $count . ' Person(en)'];

        if (!empty($filter['qualification_id'])) {
            $parts[] = 'Qualifikation: ' . $client->Qualifications()->find($filter['qualification_id'])->name;
        }
        if (!empty($filter['origin_type'])) {
            $parts[] = 'Herkunftstyp: ' . (Client_user::ORIGIN_LABELS[$filter['origin_type']] ?? Client_user::ORIGIN_UNKNOWN_LABEL);
        }
        if (!empty($filter['origin'])) {
            $parts[] = 'Herkunft: ' . $filter['origin'];
        }
        return implode(', ', $parts);
    }

    private function writeCsvRow($out, $row)
    {
        fputcsv($out, array_map([$this, 'escapeFormula'], $row), ';', '"', '');
    }

    /**
     * Verhindert, dass Excel Benutzereingaben als Formel ausführt. Telefonnummern (+49 ...) bleiben unverändert.
     */
    private function escapeFormula($value)
    {
        $value = (string) $value;
        if (preg_match('/^[=+\-@\t\r]/', $value) && !preg_match('/^\+[0-9 ()\/-]+$/', $value)) {
            return "'" . $value;
        }
        return $value;
    }

    private function messages()
    {
        return [
            'user_ids.required' => 'Es wurde keine Person ausgewählt.',
            'activityStatus.*' => 'Bitte einen gültigen Status auswählen.',
            'reason.required' => 'Bei einer Statusänderung muss ein Grund angegeben werden.',
            'helperOriginType.*' => 'Bitte einen Herkunftstyp auswählen.',
            'helperOriginName.required' => 'Bitte die Herkunfts-Gliederung angeben.',
            'helperOriginName.not_regex' => 'Die Herkunfts-Gliederung darf keine Anführungszeichen (") und keine spitzen Klammern enthalten.',
            'max' => 'Der Text darf höchstens :max Zeichen lang sein.',
        ];
    }
}
