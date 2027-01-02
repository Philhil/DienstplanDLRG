<?php

namespace Tests\Feature\Concerns;

use App\Client;
use App\Notifications\PushMessage;
use App\NotificationSetting;
use App\PushSubscription;
use App\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\VAPID;

/** Push notifications with new keys, nothing is sent to a real push service. */
trait UsesPush
{
    private $client;
    private $admin;
    private $member;

    /** A client with an admin and a member who both have a device. */
    private function preparePush()
    {
        $keys = VAPID::createVapidKeys();
        config(['webpush.vapid.public_key' => $keys['publicKey'], 'webpush.vapid.private_key' => $keys['privateKey'],
            'queue.default' => 'sync', 'mail.default' => 'array']);
        Http::preventStrayRequests();

        $this->client = $this->makeClient('Musterstadt');
        $this->admin = $this->makeMember($this->client, true);
        $this->member = $this->makeMember($this->client);
        $this->addDevice($this->admin);
        $this->addDevice($this->member);
    }

    /** What a browser sends for a new device. */
    private function device($name)
    {
        return ['endpoint' => 'https://fcm.googleapis.com/fcm/send/' . $name,
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]];
    }

    private function addDevice(User $user)
    {
        $device = $this->device('user' . $user->id);

        return PushSubscription::register($user, $device['endpoint'], $device['keys']['p256dh'], $device['keys']['auth']);
    }

    private function choosePush(User $user, $type, $enabled = true)
    {
        NotificationSetting::updateOrCreate(['user_id' => $user->id, 'type' => $type, 'channel' => 'push'], ['enabled' => $enabled]);
    }

    /** @return array id of the user => titles and texts that were sent since the last call */
    private function pushed()
    {
        $sent = [];
        foreach (User::orderBy('id')->get() as $user) {
            foreach (Notification::sent($user, PushMessage::class) as $push) {
                $sent[$user->id][] = $push->message['title'] . ' | ' . $push->message['body'];
            }
        }
        Notification::fake();

        return $sent;
    }

    private function work()
    {
        //the worker stops above its memory limit, and all tests together need more than the default of 128 MB
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 1024]);
    }
}
