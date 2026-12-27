<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\Client;
use App\Http\Controllers\Concerns\ManagesGroupMembers;
use App\WhatsappGroup;
use App\WhatsappGroupCheck;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WhatsappGroupController extends Controller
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
     * Übersicht der WhatsApp-Gruppen der aktuellen Gliederung.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $groups = $this->client()->whatsappGroups()->with('qualifications', 'lastCheckedBy')->get();

        return view('whatsappgroup.index', compact('groups'));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return $this->form(new WhatsappGroup());
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $group = $this->save($request, $this->client()->whatsappGroups()->make());

        Session::flash('successmessage', 'WhatsApp-Gruppe angelegt');
        return redirect(route('whatsappgroup.show', $group->id));
    }

    /**
     * Abgleich starten und, falls nötig, Personen zuordnen.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        $group = $this->findGroup($id);
        $qualifications = $this->client()->Qualifications()->get();

        return view('whatsappgroup.show', compact('group', 'qualifications') + $this->memberViewData($request, $group));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        return $this->form($this->findGroup($id));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $group = $this->save($request, $this->findGroup($id));

        Session::flash('successmessage', 'WhatsApp-Gruppe gespeichert');
        return redirect(route('whatsappgroup.show', $group->id));
    }

    /**
     * Löscht nur die Einstellungen im Tool, nicht die Gruppe in WhatsApp.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $this->findGroup($id)->delete();

        Session::flash('successmessage', 'WhatsApp-Gruppe aus dem Tool gelöscht');
        return redirect(route('whatsappgroup.index'));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function addMembers(Request $request, $id)
    {
        $group = $this->findGroup($id);
        $added = $this->attachMembers($request, $group, ActivityLog::WHATSAPPGROUP_ASSIGNED, 'whatsappgroup', $group->name);

        Session::flash('successmessage', $added . ' Person(en) hinzugefügt');
        return redirect(route('whatsappgroup.show', $group->id));
    }

    /**
     * @return \Illuminate\Http\Response
     */
    public function removeMembers(Request $request, $id)
    {
        $group = $this->findGroup($id);
        $removed = $this->detachMembers($request, $group, ActivityLog::WHATSAPPGROUP_REMOVED, 'whatsappgroup', $group->name);

        Session::flash('successmessage', $removed . ' Person(en) entfernt');
        return redirect(route('whatsappgroup.show', $group->id));
    }

    /**
     * Vergleicht die hochgeladene Teilnehmerliste mit den Regeln der Gruppe.
     * Die Teilnehmer werden nur angezeigt und nicht gespeichert.
     *
     * @return \Illuminate\Http\Response
     */
    public function check(Request $request, $id)
    {
        $group = $this->findGroup($id);
        $request->validate(['participants' => ['required', 'file', 'max:1024']], [
            'participants.*' => 'Bitte eine CSV-Datei mit den Teilnehmern auswählen (höchstens 1 MB).',
        ]);

        $file = $request->file('participants');
        $filename = $file->getClientOriginalName();
        $participants = $this->readParticipants($file->get());
        $check = new WhatsappGroupCheck($group, $participants);

        DB::transaction(function () use ($group, $participants, $check) {
            $group->last_checked_at = Carbon::now();
            $group->last_checked_by = Auth::user()->id;
            $group->save();

            ActivityLog::record(ActivityLog::WHATSAPPGROUP_CHECK, $group->client_id, $this->client(), ['whatsapp_check' => [
                'old' => null,
                'new' => $group->name . ': ' . count($participants) . ' Teilnehmer, ' . count($check->remove) . ' raus, '
                    . count($check->add) . ' rein, ' . count($check->review) . ' zu prüfen',
            ]]);
        });

        return view('whatsappgroup.check', compact('group', 'check', 'filename', 'participants'));
    }

    /**
     * Liest eine CSV-Datei mit den Spalten nummer;name.
     */
    private function readParticipants($content)
    {
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $content = preg_replace('/^\x{FEFF}/u', '', $content);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, ';', '"', '')) !== false) {
            if (trim(implode('', $row)) !== '') {
                $rows[] = array_map('trim', $row);
            }
        }
        fclose($stream);

        $header = array_map('mb_strtolower', array_shift($rows) ?? []);
        $number = array_search('nummer', $header, true);
        $name = array_search('name', $header, true);
        if ($number === false || $name === false) {
            $this->rejectFile('Die Datei hat nicht das erwartete Format. Die erste Zeile muss "nummer;name" lauten.');
        }
        if (empty($rows)) {
            $this->rejectFile('Die Datei enthält keine Teilnehmer.');
        }

        return array_map(function ($row) use ($number, $name) {
            $value = $row[$number] ?? '';
            //z. B. 4,91511E+12
            if (preg_match('/\dE\+?\d/i', $value)) {
                $this->rejectFile('Die Nummern wurden von Excel gekürzt. Bitte die CSV-Datei direkt hochladen, ohne sie vorher in Excel zu speichern.');
            }
            return ['number' => $value, 'name' => $row[$name] ?? ''];
        }, $rows);
    }

    private function rejectFile($message)
    {
        throw ValidationException::withMessages(['participants' => $message]);
    }

    private function form(WhatsappGroup $group)
    {
        $qualifications = $this->client()->Qualifications()->get();
        $selected = $group->exists ? $group->qualifications()->pluck('qualifications.id')->all() : [];

        return view('whatsappgroup.form', compact('group', 'qualifications', 'selected'));
    }

    private function save(Request $request, WhatsappGroup $group)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('whatsapp_groups', 'name')
                ->where('client_id', Auth::user()->currentclient_id)->ignore($group)],
            'mode' => ['required', Rule::in(array_keys(WhatsappGroup::MODES))],
            'allow_yellow' => ['required', 'boolean'],
            'qualification_ids' => ['nullable', 'array'],
            'qualification_ids.*' => ['integer', Rule::exists('qualifications', 'id')->where('client_id', Auth::user()->currentclient_id)],
            'exceptions' => ['nullable', 'string', 'max:5000', function ($attribute, $value, $fail) {
                $invalid = array_keys(array_filter(WhatsappGroup::parseExceptions($value), 'is_null'));
                if (!empty($invalid)) {
                    $fail('Keine gültige Nummer: ' . implode(', ', $invalid));
                }
            }],
        ], [
            'name.required' => 'Bitte einen Namen angeben.',
            'name.unique' => 'Es gibt bereits eine WhatsApp-Gruppe mit diesem Namen.',
            'mode.*' => 'Bitte auswählen, wer in die Gruppe darf.',
            'max' => 'Der Text darf höchstens :max Zeichen lang sein.',
        ]);

        return DB::transaction(function () use ($group, $data) {
            $group->fill($data)->save();
            $group->qualifications()->sync($data['qualification_ids'] ?? []);

            return $group;
        });
    }

    private function client()
    {
        return Client::findOrFail(Auth::user()->currentclient_id);
    }

    private function findGroup($id)
    {
        $group = WhatsappGroup::findOrFail($id);

        //check if group is of own client
        if ($group->client_id != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }

        return $group;
    }
}
