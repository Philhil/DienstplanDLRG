<?php

namespace App\Listeners;

use App\Mail\NewsToMail;
use App\Qualification_user;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

class OnCreateNews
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
     * @param  OnCreateNews  $event
     * @return void
     */
    public function handle(\App\Events\OnCreateNews $event)
    {
        $client = $event->news->client()->first();

        $qualification_ids = $event->news->qualifications()->pluck('qualifications.id');

        if ($qualification_ids->isNotEmpty()) {
            //always individually, a mailing list would reach everybody
            //one mail per user, even with several of the qualifications
            $users = $client->user()->whereIn('users.id', Qualification_user::whereIn('qualification_id', $qualification_ids)->select('user_id'))->get();
            foreach ($users->unique('id') as $user) {
                Mail::to($user->email)->queue(new NewsToMail($event->news));
            }
        } elseif ($client->isMailinglistCommunication) {
            Mail::to($client->mailinglistAddress)->queue(new NewsToMail($event->news));
        } else {
            foreach ($client->user()->get() as $user) {
                Mail::to($user->email)->queue(new NewsToMail($event->news));
            }
        }


    }
}
