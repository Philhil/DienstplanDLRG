<?php

namespace App\Jobs;

use App\Client;
use App\Notifications\PushMessage;
use App\Push;
use App\PushSubscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends a push notification to some devices. */
class SendPush implements ShouldQueue
{
    use Queueable;

    /** A second try would send it again to those who already have it. */
    public $tries = 1;

    public $deleteWhenMissingModels = true;

    public function __construct(private $type, private Client $client, private array $deviceIds, private array $message)
    {
    }

    public function handle()
    {
        if (!Push::enabled()) {
            return;
        }

        //who may get it and wants it is judged again, the job may have waited
        $devices = PushSubscription::whereKey($this->deviceIds)
            ->whereIn('user_id', Push::recipients($this->type, $this->client)->select('users.id'))
            ->with('user')->get()->groupBy('user_id');

        foreach ($devices as $ofUser) {
            $user = $ofUser->first()->user->setRelation('pushSubscriptions', $ofUser);
            //wrong keys of one device must not stop the others
            rescue(fn () => $user->notifyNow(new PushMessage($this->message)));
        }
    }
}
