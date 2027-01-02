<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** What a user wants to be told about. Only choices that differ from the default are stored, one for all clients of the user. */
class NotificationSetting extends Model
{
    const MAIL = 'mail';
    const PUSH = 'push';

    const POSITION_ASSIGNED = 'position_assigned';
    const SERVICE_INFORMATION = 'service_information';
    const NEWS = 'news';
    const TRAINING = 'training';
    const WEEKLY_PLAN = 'weekly_plan';
    const QUALIFICATION_ASSIGNED = 'qualification_assigned';
    const SERVICE_CREATED = 'service_created';

    //only for training editors
    const TRAINING_REGISTERED = 'training_registered';

    //only for admins
    const POSITION_CANDIDATURE = 'position_candidature';
    const USER_REGISTERED = 'user_registered';
    const POSITION_LEFT = 'position_left';

    /** Whether a notification is sent without a stored choice. A channel that is missing here does not exist for the type. */
    const DEFAULTS = [
        self::POSITION_ASSIGNED => [self::MAIL => true, self::PUSH => true],
        self::SERVICE_INFORMATION => [self::MAIL => true, self::PUSH => true],
        self::SERVICE_CREATED => [self::PUSH => false],
        self::NEWS => [self::MAIL => true, self::PUSH => false],
        self::TRAINING => [self::MAIL => true, self::PUSH => false],
        self::WEEKLY_PLAN => [self::MAIL => true],
        self::QUALIFICATION_ASSIGNED => [self::MAIL => true],
        self::TRAINING_REGISTERED => [self::PUSH => false],
        self::POSITION_CANDIDATURE => [self::MAIL => true, self::PUSH => true],
        self::USER_REGISTERED => [self::MAIL => true, self::PUSH => true],
        self::POSITION_LEFT => [self::MAIL => true, self::PUSH => true],
    ];

    const LABELS = [
        self::POSITION_ASSIGNED => 'Ich wurde für einen Dienst eingeteilt',
        self::SERVICE_INFORMATION => 'Informationen zu meinen Diensten',
        self::SERVICE_CREATED => 'Neue Dienste, die zu meinen Qualifikationen passen',
        self::NEWS => 'News',
        self::TRAINING => 'Ankündigung von Fortbildungen',
        self::WEEKLY_PLAN => 'Wachplan',
        self::QUALIFICATION_ASSIGNED => 'Ich habe eine neue Qualifikation',
        self::TRAINING_REGISTERED => 'Jemand wird zu einer Fortbildung angemeldet',
        self::POSITION_CANDIDATURE => 'Jemand meldet sich für einen Dienst',
        self::USER_REGISTERED => 'Jemand registriert sich',
        self::POSITION_LEFT => 'Jemand trägt sich aus einem Dienst aus',
    ];

    protected $fillable = ['user_id', 'type', 'channel', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    /** The ways a notification can be sent in this installation. */
    public static function channels()
    {
        return Push::enabled() ? [self::MAIL, self::PUSH] : [self::MAIL];
    }

    /** The types the user can get at the moment, as group => types. */
    public static function visibleTypes(User $user)
    {
        $clients = $user->activeClients()->get(['clients.*', 'client_user.isAdmin', 'client_user.isTrainingEditor']);
        $administered = $clients->where('isAdmin', true);

        $types = [
            'Für mich' => array_keys(array_filter([
                self::POSITION_ASSIGNED => true,
                self::SERVICE_INFORMATION => true,
                self::SERVICE_CREATED => true,
                self::NEWS => true,
                self::TRAINING => $clients->contains('module_training', true),
                self::WEEKLY_PLAN => true, //an admin can also send it by hand
                self::QUALIFICATION_ASSIGNED => true,
            ])),
            'Fortbildungen' => array_keys(array_filter([
                self::TRAINING_REGISTERED => $clients->where('isTrainingEditor', true)->contains('module_training', true),
            ])),
            'Als Admin' => array_keys(array_filter([
                self::POSITION_CANDIDATURE => $administered->isNotEmpty(),
                self::USER_REGISTERED => $administered->isNotEmpty(),
                self::POSITION_LEFT => $administered->contains('leaveServiceAllowed', true),
            ])),
        ];
        //without push also the types that have no other channel disappear
        $sendable = fn ($type) => array_intersect(array_keys(self::DEFAULTS[$type]), self::channels());

        return array_filter(array_map(fn ($group) => array_values(array_filter($group, $sendable)), $types));
    }

    /** Saves the choices (type => bool) for the visible types of this channel, all others are ignored. */
    public static function choose(User $user, $channel, array $choices)
    {
        $types = array_filter(array_merge(...array_values(self::visibleTypes($user))), fn ($type) => isset(self::DEFAULTS[$type][$channel]));
        $choices = array_map('boolval', array_intersect_key($choices, array_flip($types)));
        [$default, $changed] = collect($choices)->partition(fn ($enabled, $type) => $enabled === self::DEFAULTS[$type][$channel]);

        self::where(['user_id' => $user->id, 'channel' => $channel])->whereIn('type', $default->keys())->delete();
        //upsert: a double click must not fail at the unique key
        self::upsert($changed->map(fn ($enabled, $type) => [
            'user_id' => $user->id, 'type' => $type, 'channel' => $channel, 'enabled' => $enabled,
        ])->values()->all(), ['user_id', 'type', 'channel'], ['enabled']);
    }
}
