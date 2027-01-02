<?php

namespace App\Listeners;

use App\Events\PositionLeft;
use App\Mail\PositionLeftMail;
use App\NotificationSetting;
use Illuminate\Support\Facades\Mail;

class PositionLeftListener
{
    /**
     * Informs the same people as a new candidature.
     *
     * @param  PositionLeft  $event
     * @return void
     */
    public function handle(PositionLeft $event)
    {
        $client = $event->position->service->client;

        foreach ($client->Admins()->wantsMail(NotificationSetting::POSITION_LEFT)->select('email')->get() as $admin)
        {
            Mail::to($admin->email)->queue(new PositionLeftMail($event->position, $event->user, $client));
        }
    }
}
