<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** What a user wants to be told about. Only choices that differ from the default are stored, one for all clients of the user. */
class NotificationSetting extends Model
{
    const MAIL = 'mail';

    /** Without a stored choice every notification is sent. */
    const DEFAULT = true;

    const POSITION_ASSIGNED = 'position_assigned';
    const SERVICE_INFORMATION = 'service_information';
    const NEWS = 'news';
    const TRAINING = 'training';
    const WEEKLY_PLAN = 'weekly_plan';
    const QUALIFICATION_ASSIGNED = 'qualification_assigned';

    //only for admins
    const POSITION_CANDIDATURE = 'position_candidature';
    const USER_REGISTERED = 'user_registered';
    const POSITION_LEFT = 'position_left';

    const LABELS = [
        self::POSITION_ASSIGNED => 'Ich wurde für einen Dienst eingeteilt',
        self::SERVICE_INFORMATION => 'Informationen zu meinen Diensten',
        self::NEWS => 'News',
        self::TRAINING => 'Ankündigung von Fortbildungen',
        self::WEEKLY_PLAN => 'Wachplan',
        self::QUALIFICATION_ASSIGNED => 'Ich habe eine neue Qualifikation',
        self::POSITION_CANDIDATURE => 'Jemand meldet sich für einen Dienst',
        self::USER_REGISTERED => 'Jemand registriert sich',
        self::POSITION_LEFT => 'Jemand trägt sich aus einem Dienst aus',
    ];

    protected $fillable = ['user_id', 'type', 'channel', 'enabled'];

    protected $casts = ['enabled' => 'boolean'];

    /** The types the user can get at the moment, as group => types. */
    public static function visibleTypes(User $user)
    {
        $clients = $user->activeClients()->get(['clients.*', 'client_user.isAdmin']);
        $administered = $clients->where('isAdmin', true);

        return array_filter([
            'Für mich' => array_keys(array_filter([
                self::POSITION_ASSIGNED => true,
                self::SERVICE_INFORMATION => true,
                self::NEWS => true,
                self::TRAINING => $clients->contains('module_training', true),
                self::WEEKLY_PLAN => true, //an admin can also send it by hand
                self::QUALIFICATION_ASSIGNED => true,
            ])),
            'Als Admin' => array_keys(array_filter([
                self::POSITION_CANDIDATURE => $administered->isNotEmpty(),
                self::USER_REGISTERED => $administered->isNotEmpty(),
                self::POSITION_LEFT => $administered->contains('leaveServiceAllowed', true),
            ])),
        ]);
    }

    /** Saves the choices (type => bool) for the visible types, all others are ignored. */
    public static function choose(User $user, $channel, array $choices)
    {
        $choices = array_map('boolval', array_intersect_key($choices, array_flip(array_merge(...array_values(self::visibleTypes($user))))));
        [$default, $changed] = collect($choices)->partition(fn ($enabled) => $enabled === self::DEFAULT);

        self::where(['user_id' => $user->id, 'channel' => $channel])->whereIn('type', $default->keys())->delete();
        //upsert: a double click must not fail at the unique key
        self::upsert($changed->map(fn ($enabled, $type) => [
            'user_id' => $user->id, 'type' => $type, 'channel' => $channel, 'enabled' => $enabled,
        ])->values()->all(), ['user_id', 'type', 'channel'], ['enabled']);
    }
}
