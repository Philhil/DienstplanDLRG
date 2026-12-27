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

        if ($event->news->qualification_id) {
            //always individually, a mailing list would reach everybody
            $users = $client->user()->whereIn('users.id', Qualification_user::where('qualification_id', $event->news->qualification_id)->select('user_id'))->get();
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
