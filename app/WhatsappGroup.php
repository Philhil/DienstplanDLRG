<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class WhatsappGroup extends Model
{
    const MODE_ASSIGNED = 'assigned';
    const MODE_RULE = 'rule';

    const MODES = [
        self::MODE_ASSIGNED => 'nur fest zugeordnete Personen',
        self::MODE_RULE => 'alle Helfer, auf die die Regel passt',
    ];

    protected $fillable = [
        'name', 'mode', 'allow_yellow', 'exceptions'
    ];

    protected $casts = [
        'allow_yellow' => 'boolean',
        'last_checked_at' => 'datetime'
    ];

    //Default der Datenbank auch für neue, noch nicht gespeicherte Models
    protected $attributes = [
        'mode' => self::MODE_ASSIGNED,
        'allow_yellow' => true,
    ];

    /**
     * Fest zugeordnete, freigegebene Personen. Nur im Modus "assigned" maßgeblich.
     */
    public function members()
    {
        return $this->belongsToMany(Client_user::class, 'whatsapp_group_client_user', 'whatsapp_group_id', 'client_user_id')
            ->where('client_user.approved', '=', true)
            ->withTimestamps();
    }

    /**
     * Im Modus "rule" genügt eine dieser Qualifikationen. Ohne Auswahl ist keine nötig.
     */
    public function qualifications()
    {
        return $this->belongsToMany(Qualification::class, 'whatsapp_group_qualification', 'whatsapp_group_id', 'qualification_id')
            ->orderBy('name');
    }

    public function lastCheckedBy()
    {
        return $this->belongsTo(User::class, 'last_checked_by');
    }

    /**
     * Zeilen der Ausnahmeliste als [eingegebene Nummer => vereinheitlichte Nummer oder null].
     */
    public static function parseExceptions($text)
    {
        $numbers = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            if (trim($line) !== '') {
                $number = trim(explode(';', $line, 2)[0]);
                $numbers[$number] = PhoneNumber::normalize($number);
            }
        }
        return $numbers;
    }
}
