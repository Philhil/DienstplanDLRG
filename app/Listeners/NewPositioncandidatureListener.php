<?php

namespace App\Listeners;

use App\Events\NewPositioncandidature;
use App\Mail\PositionCandidatureMail;
use App\NotificationSetting;
use App\User;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

class NewPositioncandidatureListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param  NewPositioncandidature  $event
     * @return void
     */
    public function handle(NewPositioncandidature $event)
    {
        $admins = $event->client->Admins()->wantsMail(NotificationSetting::POSITION_CANDIDATURE)->select('email')->get();

        foreach ($admins as $admin)
        {
            Mail::to($admin->email)->queue(new PositionCandidatureMail($event->positionCandidature, $event->client));
        }
    }
}
