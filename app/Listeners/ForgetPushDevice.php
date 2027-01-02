<?php

namespace App\Listeners;

use App\PushSubscription;
use Illuminate\Auth\Events\Login;

/** After a logout, or when somebody else logs in, this browser gets no more notifications of the previous user. */
class ForgetPushDevice
{
    public function handle($event)
    {
        $id = request()->cookie(PushSubscription::COOKIE);
        if ($id) {
            PushSubscription::whereKey($id)->when($event instanceof Login, fn ($query) => $query->where('user_id', '!=', $event->user->id))->delete();
        }
    }
}
