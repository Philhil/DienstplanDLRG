<?php

namespace App;

use Illuminate\Support\Str;

/**
 * Vergleicht die Teilnehmer einer WhatsApp-Gruppe mit den Personen, die laut Tool hinein dürfen.
 * Ändert und speichert nichts.
 */
class WhatsappGroupCheck
{
    //Listen mit Zeilen ['name', 'number', 'reason']
    public $remove = [];
    public $add = [];
    public $review = [];

    //Teilnehmer, die bleiben
    public $ok = 0;
    public $exceptions = 0;

    private $group;
    private $memberIds;
    private $qualificationIds;

    /**
     * @param array $participants Zeilen ['number' => ..., 'name' => ...] aus WhatsApp
     */
    public function __construct(WhatsappGroup $group, array $participants)
    {
        $this->group = $group;
        $this->memberIds = $group->members()->pluck('client_user.id')->all();
        $this->qualificationIds = $group->qualifications()->pluck('qualifications.id')->all();

        //Auch nicht aktive und nicht freigegebene Personen, damit der Grund genannt werden kann
        $persons = Client_user::where('client_id', $group->client_id)->with('user.qualifications')->get()
            ->sortBy(function ($person) {
                return Str::lower(Str::ascii($this->personName($person)));
            });

        $this->compare($persons, $participants);
    }

    private function compare($persons, array $participants)
    {
        $byNumber = $persons->groupBy(function ($person) {
            return PhoneNumber::normalize($person->user->mobilenumber) ?? '';
        });
        $byName = $persons->groupBy(function ($person) {
            return $this->nameKey($this->personName($person));
        });
        $exceptions = array_filter(WhatsappGroup::parseExceptions($this->group->exceptions));

        $present = [];
        //Personen, die bereits unter "bitte prüfen" stehen
        $handled = [];

        foreach ($participants as $participant) {
            $number = PhoneNumber::normalize($participant['number']);
            if ($number === null) {
                $this->review[] = $this->row($participant['name'], $participant['number'], 'Teilnehmer ohne lesbare Nummer');
                continue;
            }
            if (isset($present[$number])) {
                continue;
            }
            $present[$number] = true;

            if (in_array($number, $exceptions, true)) {
                $this->exceptions++;
                continue;
            }

            $matches = $byNumber->get($number);
            if ($matches === null) {
                $sameName = $byName->get($this->nameKey($participant['name']));
                if ($sameName !== null) {
                    $handled = array_merge($handled, $sameName->pluck('id')->all());
                    $this->review[] = $this->row($participant['name'], $number,
                        'Nummer im Tool unbekannt, aber eine Person mit diesem Namen vorhanden. Nummer im Tool veraltet?');
                } else {
                    $this->remove[] = $this->row($participant['name'], $number, 'Nummer in dieser Gliederung unbekannt');
                }
                continue;
            }

            $reasons = $matches->map(function ($person) {
                return $this->denialReason($person);
            });
            $names = $matches->map(function ($person) {
                return $this->personName($person);
            })->implode(' / ');

            if ($reasons->filter()->isEmpty()) {
                $this->ok++;
            } elseif ($reasons->filter()->count() < $reasons->count()) {
                $this->review[] = $this->row($names, $number, 'Nummer bei mehreren Personen hinterlegt, nicht alle dürfen in die Gruppe');
            } else {
                $this->remove[] = $this->row($names, $number, $reasons->unique()->implode(' / '));
            }
        }

        foreach ($persons as $person) {
            if (in_array($person->id, $handled) || $this->denialReason($person) !== null) {
                continue;
            }
            $number = PhoneNumber::normalize($person->user->mobilenumber);
            if ($number === null) {
                $this->review[] = $this->row($this->personName($person), $person->user->mobilenumber,
                    'Darf in die Gruppe, hat im Tool aber keine gültige Handynummer');
            } elseif (!isset($present[$number])) {
                $this->add[] = $this->row($this->personName($person), $number, '');
            }
        }
    }

    /**
     * Grund, warum eine Person nicht in die Gruppe darf, sonst null.
     */
    private function denialReason(Client_user $person)
    {
        if (!$person->approved) {
            return 'nicht freigegeben';
        }
        if (!$person->isAvailable()) {
            return 'Status "' . $person->statusLabel() . '"';
        }
        if ($person->activityStatus === Client_user::STATUS_YELLOW && !$this->group->allow_yellow) {
            return 'Status "' . $person->statusLabel() . '" ist in dieser Gruppe nicht erlaubt';
        }
        if ($this->group->mode === WhatsappGroup::MODE_ASSIGNED) {
            return in_array($person->id, $this->memberIds) ? null : 'nicht zugeordnet';
        }
        if (!empty($this->qualificationIds) && $person->user->qualifications->whereIn('id', $this->qualificationIds)->isEmpty()) {
            return 'Qualifikation fehlt';
        }
        return null;
    }

    private function personName(Client_user $person)
    {
        return $person->user->name . ', ' . $person->user->first_name;
    }

    /**
     * Name unabhängig von Reihenfolge, Groß-/Kleinschreibung und Satzzeichen.
     */
    private function nameKey($name)
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $name)), -1, PREG_SPLIT_NO_EMPTY);
        sort($words);
        return implode(' ', $words);
    }

    private function row($name, $number, $reason)
    {
        $normalized = PhoneNumber::normalize($number);

        return ['name' => $name, 'number' => $normalized === null ? $number : '+' . $normalized, 'reason' => $reason];
    }
}
