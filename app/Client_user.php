<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class Client_user extends Model
{
    const STATUS_GREEN = 'green';
    const STATUS_YELLOW = 'yellow';
    const STATUS_RED = 'red';

    const STATUS_LABELS = [
        self::STATUS_GREEN => 'Grün',
        self::STATUS_YELLOW => 'Gelb',
        self::STATUS_RED => 'Rot',
    ];

    const STATUS_DESCRIPTIONS = [
        self::STATUS_GREEN => 'aktiv, kommt zu Diensten, Einsätzen und Übungen',
        self::STATUS_YELLOW => 'inaktiv, kommt ggf. zu größeren Einsätzen',
        self::STATUS_RED => 'inaktiv, keine Alarmierung',
    ];

    //Zählt als verfügbar (alles außer Rot)
    const AVAILABLE_STATUSES = [self::STATUS_GREEN, self::STATUS_YELLOW];

    const ORIGIN_INTERNAL = 'internal';
    const ORIGIN_EXTERNAL = 'external';

    const ORIGIN_LABELS = [
        self::ORIGIN_INTERNAL => 'intern',
        self::ORIGIN_EXTERNAL => 'extern',
    ];

    const ORIGIN_UNKNOWN_LABEL = 'nicht erfasst';

    protected $table = 'client_user';

    protected $fillable = [
        'client_id',
        'user_id',
        'isAdmin'
    ];

    //Default der Datenbank auch für neue, noch nicht neu geladene Models
    protected $attributes = [
        'activityStatus' => self::STATUS_GREEN,
    ];

    protected $casts = [
        'create_at' => 'datetime'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Bereits verwendete Herkunfts-Gliederungen als Vorschläge.
     */
    public static function originNames($clientId)
    {
        return self::where('client_id', $clientId)->whereNotNull('helperOriginName')
            ->distinct()->orderBy('helperOriginName')->pluck('helperOriginName');
    }

    public function statusLabel()
    {
        return self::STATUS_LABELS[$this->activityStatus];
    }

    public function originTypeLabel()
    {
        return self::ORIGIN_LABELS[$this->helperOriginType] ?? self::ORIGIN_UNKNOWN_LABEL;
    }

    public function isAvailable()
    {
        return in_array($this->activityStatus, self::AVAILABLE_STATUSES);
    }

    /**
     * Setzt den Status und protokolliert die Änderung. Innerhalb einer Transaktion aufrufen.
     *
     * @return bool ob sich etwas geändert hat
     */
    public function changeStatus($status, $reason, User $changedBy)
    {
        if ($this->activityStatus === $status) {
            return false;
        }

        $old = $this->statusLabel();
        $this->activityStatus = $status;
        $this->save();
        $this->log(HelperLog::TYPE_STATUS, $old, $this->statusLabel(), $reason, $changedBy);

        return true;
    }

    /**
     * Setzt die Herkunft und protokolliert die Änderung. Innerhalb einer Transaktion aufrufen.
     *
     * @return bool ob sich etwas geändert hat
     */
    public function changeOrigin($type, $name, $contact, $reason, User $changedBy)
    {
        $old = $this->originDescription();
        $this->helperOriginType = $type;
        $this->helperOriginName = $name;
        //Ansprechpartner gibt es nur bei externen Helfern
        $this->helperOriginContact = $type === self::ORIGIN_EXTERNAL ? $contact : null;

        if (!$this->isDirty()) {
            return false;
        }

        $this->save();
        $this->log(HelperLog::TYPE_ORIGIN, $old, $this->originDescription(), $reason, $changedBy);

        return true;
    }

    private function originDescription()
    {
        if (empty($this->helperOriginType)) {
            return self::ORIGIN_UNKNOWN_LABEL;
        }

        $description = $this->helperOriginName . ' (' . $this->originTypeLabel() . ')';
        if (!empty($this->helperOriginContact)) {
            $description .= ', Ansprechpartner: ' . $this->helperOriginContact;
        }
        return $description;
    }

    private function log($type, $old, $new, $reason, User $changedBy)
    {
        HelperLog::create([
            'client_id' => $this->client_id,
            'user_id' => $this->user_id,
            'changed_by' => $changedBy->id,
            'type' => $type,
            'old_value' => $old,
            'new_value' => $new,
            'reason' => $reason,
        ]);
    }
}
