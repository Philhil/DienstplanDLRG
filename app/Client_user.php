<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class Client_user extends Model
{
    use HasTags;

    //Farben der Ampel, angezeigt werden die Begriffe aus STATUS_LABELS
    const STATUS_GREEN = 'green';
    const STATUS_YELLOW = 'yellow';
    const STATUS_RED = 'red';

    const STATUS_LABELS = [
        self::STATUS_GREEN => 'aktiv',
        self::STATUS_YELLOW => 'gelegentlich aktiv',
        self::STATUS_RED => 'nicht aktiv',
    ];

    const STATUS_DESCRIPTIONS = [
        self::STATUS_GREEN => 'kommt zu Diensten, Einsätzen und Übungen',
        self::STATUS_YELLOW => 'kommt ggf. zu größeren Einsätzen',
        self::STATUS_RED => 'keine Alarmierung',
    ];

    //Zählt als verfügbar (alles außer "nicht aktiv")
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
        'create_at' => 'datetime',
        'blocked_at' => 'datetime',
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

    public function isBlocked()
    {
        return $this->blocked_at !== null;
    }

    /**
     * Blocks the member in this client only. A blocked member is not approved, so every check of the approval counts:
     * no access, no mails, not in any list. Rights, status, tags and the assigned services stay. Open candidatures in the
     * future are removed. Call it inside of a transaction.
     */
    public function block($reason = null)
    {
        $this->approved = false;
        $this->blocked_at = now();
        $this->save();

        PositionCandidature::where('user_id', $this->user_id)
            ->whereHas('position.service', fn ($query) => $query->where('client_id', $this->client_id)->where('date', '>=', today()))
            ->delete();

        ActivityLog::record(ActivityLog::MEMBER_BLOCKED, $this->client_id, $this->user, [], $reason);
    }

    /** The member is approved again as before. Call it inside of a transaction. */
    public function unblock()
    {
        $this->approved = true;
        $this->blocked_at = null;
        $this->save();

        ActivityLog::record(ActivityLog::MEMBER_UNBLOCKED, $this->client_id, $this->user);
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
        //a declined recommendation belonged to the old status
        $this->dismissedStatus = null;
        $this->dismissedSeason = null;
        $this->save();
        ActivityLog::record(ActivityLog::HELPER_STATUS, $this->client_id, $this->user,
            ['activityStatus' => ['old' => $old, 'new' => $this->statusLabel()]], $reason, $changedBy);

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
        ActivityLog::record(ActivityLog::HELPER_ORIGIN, $this->client_id, $this->user,
            ['origin' => ['old' => $old, 'new' => $this->originDescription()]], $reason, $changedBy);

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
}
