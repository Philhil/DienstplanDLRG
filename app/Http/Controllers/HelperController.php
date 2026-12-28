<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\Client_user;
use App\HelperRecommendation;
use App\Tag;
use App\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HelperController extends Controller
{
    const EXPORT_SCHEMA_VERSION = 2;

    //Filterwert für Helfer ohne erfasste Herkunft
    const ORIGIN_FILTER_UNKNOWN = 'unknown';

    /**
     * Helferübersicht: Auswertung der Helfer der aktuellen Gliederung.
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
                'user' => $user,
                'membership' => $user->clientUserOf($client->id),
                'qualification_ids' => $user->qualifications->pluck('id')->all(),
            ];
        });

        $status_counts = $this->countByStatus($helpers);

        //"nicht aktiv" zählt in keiner der folgenden Kennzahlen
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

        $recommendation = new HelperRecommendation($client);
        $recommendations = $recommendation->for($helpers->pluck('membership'));
        $counted = $recommendation->sourceNames();
        $open = $helpers->filter(function ($helper) use ($recommendations) {
            return $recommendations->has($helper->membership->user_id) || $this->lacksOrigin($helper->membership);
        });
        //only admins of the client see and set the tags of its users
        $showTags = Auth::user()->isAdmin();
        if ($showTags) {
            (new Collection($open->pluck('membership')->all()))->load('tags');
        }

        $last_export = ActivityLog::ofClient($client->id)->where('action', ActivityLog::HELPER_EXPORT)
            ->with('actor')->newestFirst()->first();

        return view('helper.index', compact('client', 'filter', 'origin_names', 'status_counts',
            'origin_type_counts', 'qualifications', 'origins', 'last_export', 'recommendations', 'open', 'showTags', 'counted'));
    }

    /**
     * CSV-Export der aktiven Helfer, optional inklusive der gelegentlich aktiven.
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

        //only admins of the client see the tags of its users, internal ones too
        $showTags = Auth::user()->isAdmin();
        $filter['tags'] = $showTags ? $this->requestedTags($request) ?? [] : [];

        $statuses = !empty($filter['include_yellow']) ? Client_user::AVAILABLE_STATUSES : [Client_user::STATUS_GREEN];
        $users = $this->helperQuery($filter)->approvedInClient($client->id, $statuses)->get();
        if ($showTags) {
            (new Collection($users->map->clientUserOf($client->id)->all()))->load('tags');
        }

        $rows = $users->map(function ($user) use ($client, $showTags) {
            $membership = $user->clientUserOf($client->id);

            return [
                self::EXPORT_SCHEMA_VERSION,
                $client->name,
                $user->name,
                $user->first_name,
                $user->mobilenumberText(),
                $membership->activityStatus,
                $membership->helperOriginType === null ? '' : $membership->originTypeLabel(),
                $membership->helperOriginName,
                $user->qualifications->pluck('short')->implode('|'),
                $showTags ? $membership->tags->pluck('name')->implode('|') : '',
            ];
        });

        ActivityLog::record(ActivityLog::HELPER_EXPORT, $client->id, $client,
            ['export' => ['old' => null, 'new' => $this->describeExport($client, $filter, $rows->count())]]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); //BOM, damit Excel UTF-8 erkennt
            $this->writeCsvRow($out, [
                'schema_version', 'einsatz_gliederung', 'nachname', 'vorname', 'mobilnummer', 'aktivstatus_ampel',
                'herkunftstyp', 'herkunft_gliederung', 'qualifikationen', 'tags',
            ]);
            foreach ($rows as $row) {
                $this->writeCsvRow($out, $row);
            }
            fclose($out);
        }, 'helferliste_' . (!empty($filter['include_yellow']) ? 'aktiv_gelegentlich' : 'aktiv') . '_' . Carbon::now()->format('Y-m-d') . '.csv', [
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

        $data = $request->validate($this->selectionRules() + [
            'activityStatus' => ['required', Rule::in(array_keys(Client_user::STATUS_LABELS))],
            'reason' => ['required', 'string', 'max:191'],
        ], $this->messages());

        $changed = DB::transaction(function () use ($data) {
            return $this->lockMemberships($data['user_ids'])->filter(function ($membership) use ($data) {
                return $membership->changeStatus($data['activityStatus'], $data['reason'], Auth::user());
            })->count();
        });

        Session::flash('successmessage', 'Status bei ' . $changed . ' Person(en) geändert');
        return redirect(route('user.index'));
    }

    /**
     * Übernimmt für die ausgewählten Personen den empfohlenen Status.
     *
     * @return \Illuminate\Http\Response
     */
    public function applyRecommendations(Request $request)
    {
        $this->abortIfNoAdmin();

        $data = $request->validate($this->selectionRules() + [
            'recommended' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:100'],
        ], $this->messages());

        $changed = DB::transaction(function () use ($data) {
            $memberships = $this->lockMemberships($data['user_ids']);
            $recommendations = $this->shownRecommendations(new HelperRecommendation(Auth::user()->currentclient()), $memberships, $data);

            return $memberships->whereIn('user_id', $recommendations->keys())->filter(function ($membership) use ($data, $recommendations) {
                $recommendation = $recommendations->get($membership->user_id);
                $reason = ($data['reason'] ?? null) ? $data['reason'] . ' (' . $recommendation->reason . ')' : $recommendation->reason;
                return $membership->changeStatus($recommendation->status, $reason, Auth::user());
            })->count();
        });

        Session::flash('successmessage', 'Empfehlung bei ' . $changed . ' Person(en) übernommen');
        return $this->redirectToOverview($request);
    }

    /**
     * Lehnt die Empfehlung bei den ausgewählten Personen ab, der Status bleibt.
     *
     * @return \Illuminate\Http\Response
     */
    public function dismissRecommendations(Request $request)
    {
        $this->abortIfNoAdmin();

        $data = $request->validate($this->selectionRules() + ['recommended' => ['nullable', 'array']], $this->messages());

        $dismissed = DB::transaction(function () use ($data) {
            $memberships = $this->lockMemberships($data['user_ids'])->keyBy('user_id');
            $recommendation = new HelperRecommendation(Auth::user()->currentclient());

            return $this->shownRecommendations($recommendation, $memberships, $data)
                ->each(fn ($recommended, $userId) => $recommendation->dismiss($memberships[$userId], $recommended, Auth::user()))->count();
        });

        Session::flash('successmessage', 'Empfehlung bei ' . $dismissed . ' Person(en) abgelehnt');
        return $this->redirectToOverview($request);
    }

    /**
     * Setzt die Herkunft für die ausgewählten Personen.
     *
     * @return \Illuminate\Http\Response
     */
    public function updateOrigin(Request $request)
    {
        $this->abortIfNoAdmin();

        $data = $request->validate($this->selectionRules() + $this->originRules(), $this->messages());

        $changed = DB::transaction(function () use ($data) {
            return $this->lockMemberships($data['user_ids'])->filter(function ($membership) use ($data) {
                //eine vorhandene Herkunft wird hier nicht überschrieben
                return $membership->helperOriginType === null && $membership->changeOrigin($data['helperOriginType'],
                    $data['helperOriginName'], $data['helperOriginContact'] ?? null, null, Auth::user());
            })->count();
        });

        Session::flash('successmessage', 'Herkunft bei ' . $changed . ' Person(en) gespeichert');
        return $this->redirectToOverview($request);
    }

    /**
     * Ergänzt Tags bei den ausgewählten Personen, vorhandene bleiben.
     *
     * @return \Illuminate\Http\Response
     */
    public function addTags(Request $request)
    {
        if (!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $data = $request->validate($this->selectionRules(), $this->messages());
        $tags = $this->requestedTags($request);
        if (!$tags) {
            throw ValidationException::withMessages(['tags' => 'Bitte mindestens einen Tag auswählen.']);
        }

        DB::transaction(function () use ($data, $tags) {
            foreach ($this->lockMemberships($data['user_ids']) as $membership) {
                $membership->tags()->syncWithoutDetaching($tags);
            }
        });

        Session::flash('successmessage', 'Tags bei ' . count($data['user_ids']) . ' Person(en) ergänzt');
        return $this->redirectToOverview($request);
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
            ] + $this->originRules(), $this->messages());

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

    /**
     * Nur Empfehlungen, die so auf der Seite standen, sie können sich inzwischen geändert haben.
     */
    private function shownRecommendations(HelperRecommendation $recommendation, $memberships, array $data)
    {
        return $recommendation->for($memberships)
            ->filter(fn ($recommended, $userId) => $recommended->status === ($data['recommended'][$userId] ?? null));
    }

    private function selectionRules()
    {
        return [
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['integer', 'distinct'],
        ];
    }

    private function originRules()
    {
        return [
            'helperOriginType' => ['required', Rule::in(array_keys(Client_user::ORIGIN_LABELS))],
            //Anführungszeichen und spitze Klammern zerstören den Spaltenfilter der Benutzerliste
            'helperOriginName' => ['required', 'string', 'max:191', 'not_regex:/["<>]/'],
            'helperOriginContact' => ['nullable', 'string', 'max:191'],
        ];
    }

    /**
     * Mitgliedschaften der Personen, alle müssen zur aktuellen Gliederung gehören. Innerhalb einer Transaktion aufrufen.
     */
    private function lockMemberships(array $userIds)
    {
        $memberships = Client_user::where('client_id', Auth::user()->currentclient_id)
            ->whereIn('user_id', $userIds)->with('user')->lockForUpdate()->get();

        if ($memberships->pluck('user_id')->unique()->count() !== count($userIds)) {
            abort(402, "Nope.");
        }

        return $memberships;
    }

    /**
     * Wer nicht aktiv ist, wird nicht mehr ausgewertet und braucht deshalb keine Herkunft.
     */
    private function lacksOrigin(Client_user $membership)
    {
        return $membership->helperOriginType === null && $membership->isAvailable();
    }

    private function redirectToOverview(Request $request)
    {
        return redirect(route('helper.index', array_filter($request->only('origin_type', 'origin'), 'is_string')) . '#helper-open');
    }

    private function originTypeFilters()
    {
        return array_merge(array_keys(Client_user::ORIGIN_LABELS), [self::ORIGIN_FILTER_UNKNOWN]);
    }

    /**
     * Freigegebene Helfer der aktuellen Gliederung, eingeschränkt durch die Filter der Helferübersicht.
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

        if (!empty($filter['origin_type']) || !empty($filter['origin']) || !empty($filter['tags'])) {
            $query->whereHas('client_user', function ($query) use ($filter, $clientId) {
                $query->where('client_user.client_id', '=', $clientId)->withTags($filter['tags'] ?? []);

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
        $parts = ['CSV ' . (!empty($filter['include_yellow']) ? 'aktiv + gelegentlich aktiv' : 'nur aktiv'), $count . ' Person(en)'];

        if (!empty($filter['qualification_id'])) {
            $parts[] = 'Qualifikation: ' . $client->Qualifications()->find($filter['qualification_id'])->name;
        }
        if (!empty($filter['origin_type'])) {
            $parts[] = 'Herkunftstyp: ' . (Client_user::ORIGIN_LABELS[$filter['origin_type']] ?? Client_user::ORIGIN_UNKNOWN_LABEL);
        }
        if (!empty($filter['origin'])) {
            $parts[] = 'Herkunft: ' . $filter['origin'];
        }
        if (!empty($filter['tags'])) {
            $parts[] = 'Tags: ' . Tag::ordered()->whereIn('id', $filter['tags'])->pluck('name')->implode(' oder ');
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
