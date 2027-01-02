<?php

namespace App;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\PushSubscription as BaseSubscription;

/** A device that gets push notifications. It belongs to the user who switched them on last. */
class PushSubscription extends BaseSubscription
{
    const MAX_PER_USER = 10;

    /** Id of the subscription of this browser. Needed for the logout, also if the session has already expired. */
    const COOKIE = 'push_device';

    /**
     * The address comes from the browser and the server sends requests to it, so only the known push services are allowed:
     * Google, Apple, Mozilla, Microsoft. The host is directly followed by the path, no port and no user.
     */
    const ENDPOINT = '~^https://(fcm\.googleapis\.com|([a-z0-9-]+\.)+push\.apple\.com|([a-z0-9-]+\.)+push\.services\.mozilla\.com|([a-z0-9-]+\.)+notify\.windows\.com)/[A-Za-z0-9._\~:/?&=%+,;@!$*()-]+$~D';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function register(User $user, $endpoint, $publicKey, $authToken)
    {
        $subscription = DB::transaction(function () use ($user, $endpoint, $publicKey, $authToken) {
            self::where('endpoint', $endpoint)->delete();
            $subscription = self::forceCreate([
                'user_id' => $user->id, 'endpoint' => $endpoint, 'public_key' => $publicKey, 'auth_token' => $authToken,
            ]);

            $newest = $user->pushSubscriptions()->latest('id')->limit(self::MAX_PER_USER)->pluck('id');
            $user->pushSubscriptions()->whereNotIn('id', $newest)->delete();

            return $subscription;
        }, 3);
        $subscription->rememberInBrowser();

        return $subscription;
    }

    public function rememberInBrowser()
    {
        Cookie::queue(Cookie::forever(self::COOKIE, (string) $this->id));
    }
}
