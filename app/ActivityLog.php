<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Änderungsprotokoll: wer hat wann was (alt -> neu) warum geändert. Einträge werden nur mit record() geschrieben
 * und nie geändert. Gelöscht werden sie nur mit removeDeletedUsers().
 *
 * Eloquent has an own property $changes: inside of this class use getAttribute('changes').
 */
class ActivityLog extends Model
{
    const UPDATED_AT = null;

    const HELPER_STATUS = 'helper.status';
    const HELPER_DISMISSED = 'helper.dismissed';
    const HELPER_ORIGIN = 'helper.origin';
    const HELPER_EXPORT = 'helper.export';
    const MEMBER_APPLIED = 'member.applied';
    const MEMBER_WITHDRAWN = 'member.withdrawn';
    const MEMBER_APPROVED = 'member.approved';
    const MEMBER_DECLINED = 'member.declined';
    const MEMBER_RIGHTS = 'member.rights';
    const MEMBER_BLOCKED = 'member.blocked';
    const MEMBER_UNBLOCKED = 'member.unblocked';
    const MEMBER_REMOVED = 'member.removed';
    const QUALIFICATION_ASSIGNED = 'qualification.assigned';
    const QUALIFICATION_REMOVED = 'qualification.removed';
    const USER_UPDATED = 'user.updated';
    const USER_DELETED = 'user.deleted';
    const CLIENT_MODULES = 'client.modules';
    const ASSISTANT_CREATED = 'assistant.created';
    const ASSISTANT_CHANGED = 'assistant.changed';
    const ASSISTANT_TRAINING_CREATED = 'assistant.training_created';
    const ASSISTANT_NEWS_CREATED = 'assistant.news_created';
    const ASSISTANT_CALENDAR_CREATED = 'assistant.calendar_created';

    const ACTION_LABELS = [
        self::HELPER_STATUS => 'Einsatzstatus geändert',
        self::HELPER_DISMISSED => 'Empfehlung abgelehnt',
        self::HELPER_ORIGIN => 'Herkunft geändert',
        self::HELPER_EXPORT => 'Helferliste exportiert',
        self::MEMBER_APPLIED => 'Aufnahme beantragt',
        self::MEMBER_WITHDRAWN => 'Antrag zurückgezogen',
        self::MEMBER_APPROVED => 'Benutzer freigegeben',
        self::MEMBER_DECLINED => 'Aufnahme abgelehnt',
        self::MEMBER_RIGHTS => 'Rechte geändert',
        self::MEMBER_BLOCKED => 'In der Gliederung gesperrt',
        self::MEMBER_UNBLOCKED => 'Sperre aufgehoben',
        self::MEMBER_REMOVED => 'Aus Gliederung entfernt',
        self::QUALIFICATION_ASSIGNED => 'Qualifikation zugeordnet',
        self::QUALIFICATION_REMOVED => 'Qualifikation entfernt',
        self::USER_UPDATED => 'Benutzerdaten geändert',
        self::USER_DELETED => 'Benutzer gelöscht',
        self::CLIENT_MODULES => 'Module geändert',
        self::ASSISTANT_CREATED => 'Dienst mit KI-Assistent angelegt',
        self::ASSISTANT_CHANGED => 'Dienst mit KI-Assistent geändert',
        self::ASSISTANT_TRAINING_CREATED => 'Fortbildung mit KI-Assistent angelegt',
        self::ASSISTANT_NEWS_CREATED => 'News mit KI-Assistent angelegt',
        self::ASSISTANT_CALENDAR_CREATED => 'Termin mit KI-Assistent angelegt',
    ];

    const FIELD_LABELS = [
        'activityStatus' => 'Status',
        'recommendation' => 'Empfohlener Status',
        'origin' => 'Herkunft',
        'export' => 'Umfang',
        'member_approved' => 'Freigabe in der Gliederung',
        'approved' => 'Konto freigegeben',
        'isAdmin' => 'Administrator',
        'isTrainingEditor' => 'Fortbildungs-Editor',
        'isStatisticEditor' => 'Statistik-Editor',
        'qualification' => 'Qualifikation',
        'name' => 'Nachname',
        'first_name' => 'Vorname',
        'email' => 'E-Mail',
        'mobilenumber' => 'Handynummer',
        'role' => 'Rolle',
        'password' => 'Passwort',
        'profile_picture' => 'Profilbild',
        'module_training' => 'Modul Fortbildungen',
        'module_training_credit' => 'Modul Fortbildungspunkte',
        'module_statistic' => 'Modul Statistik',
        'module_survey' => 'Modul Abfragen',
        'module_assistant' => 'Modul KI-Assistent',
        'service' => 'Dienst',
        'training' => 'Fortbildung',
        'news' => 'News',
        'calendar' => 'Termin',
        'service_change' => 'Änderung',
    ];

    const SUBJECT_TYPES = [
        User::class => 'user',
        Client::class => 'client',
    ];

    //only the fact of the change is stored, never the value
    const SECRET_FIELDS = ['password', 'remember_token', 'ical_token'];

    const KEEP_DELETED_USERS_YEARS = 1;

    protected $fillable = [
        'client_id', 'actor_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'reason'
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    protected static function booted()
    {
        static::updating(function () {
            throw new \LogicException('Entries of the history must not be changed.');
        });
    }

    /**
     * Schreibt einen Eintrag. In der Transaktion der Änderung aufrufen und nur, wenn sich etwas geändert hat.
     *
     * @param  string  $action  one of the constants
     * @param  int|null  $clientId
     * @param  Model  $subject  what was changed, see SUBJECT_TYPES
     * @param  array  $changes  field => ['old' => ..., 'new' => ...]
     * @param  string|null  $reason
     * @param  User|null  $actor  default: the logged in user
     */
    public static function record($action, $clientId, Model $subject, array $changes = [], $reason = null, ?User $actor = null)
    {
        foreach (array_intersect(array_keys($changes), self::SECRET_FIELDS) as $field) {
            $changes[$field] = ['old' => null, 'new' => 'geändert'];
        }

        return self::create([
            'client_id' => $clientId,
            'actor_id' => $actor ? $actor->id : Auth::id(),
            'action' => $action,
            'subject_type' => self::SUBJECT_TYPES[get_class($subject)],
            'subject_id' => $subject->id,
            'subject_label' => $subject instanceof User ? $subject->first_name . ' ' . $subject->name : $subject->name,
            'changes' => $changes ?: null,
            'reason' => $reason,
        ]);
    }

    /**
     * Removes the whole history of a user one year after the account was deleted. Users who only left a client or are
     * no longer approved there still exist and keep their history.
     * Can run at any time, also again after a backup was restored.
     *
     * @return int  number of removed entries
     */
    public static function removeDeletedUsers()
    {
        $userIds = self::where(['action' => self::USER_DELETED, 'subject_type' => 'user'])
            ->where('created_at', '<=', Carbon::now()->subYears(self::KEEP_DELETED_USERS_YEARS))
            ->whereNotIn('subject_id', User::select('id'))
            ->distinct()->pluck('subject_id');

        return self::where('subject_type', 'user')->whereIn('subject_id', $userIds)->delete();
    }

    /** The fields that differ, in the format of record(). */
    public static function diff(array $old, array $new)
    {
        $changes = [];
        foreach ($new as $field => $value) {
            //as strings: forms send "1" and "" for 1 and null
            if ((string) $old[$field] !== (string) $value) {
                $changes[$field] = ['old' => $old[$field], 'new' => $value];
            }
        }
        return $changes;
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    //only useful if subject_type is "user"
    public function subjectUser()
    {
        return $this->belongsTo(User::class, 'subject_id');
    }

    public function scopeOfClient($query, $clientId)
    {
        return $query->where('client_id', $clientId);
    }

    public function scopeAboutUser($query, $userId)
    {
        return $query->where(['subject_type' => 'user', 'subject_id' => $userId]);
    }

    public function scopeNewestFirst($query)
    {
        return $query->latest()->latest('id');
    }

    public function actionLabel()
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function actorName()
    {
        if ($this->actor_id === null) {
            return 'System';
        }
        return $this->actor ? $this->actor->first_name . ' ' . $this->actor->name : self::deletedUser($this->actor_id);
    }

    public function subjectName()
    {
        if ($this->subject_type === 'user' && !$this->subjectUser) {
            return $this->subject_label . ' - ' . self::deletedUser($this->subject_id);
        }
        return $this->subject_label;
    }

    /** One line of plain text for each changed field. */
    public function changeLines()
    {
        $lines = [];
        foreach ($this->getAttribute('changes') ?? [] as $field => $change) {
            $line = (self::FIELD_LABELS[$field] ?? $field) . ': ';
            if ($change['old'] !== null) {
                $line .= self::valueText($change['old'], $field) . ' → ';
            }
            $lines[] = $line . self::valueText($change['new'], $field);
        }
        return $lines;
    }

    private static function deletedUser($id)
    {
        return 'Gelöschter Benutzer (#' . $id . ')';
    }

    private static function valueText($value, $field)
    {
        if ($field === 'mobilenumber') {
            $value = PhoneNumber::format($value);
        }
        if (is_bool($value)) {
            return $value ? 'ja' : 'nein';
        }
        return (string) $value === '' ? '–' : $value;
    }
}
