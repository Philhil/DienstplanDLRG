<?php

namespace App\Listeners;

use App\Mail\NewsToMail;
use App\News;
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
        $news = $event->news;
        foreach (News::mailAddresses($news->client, $news->qualifications()->pluck('qualifications.id')->all()) as $address) {
            Mail::to($address)->queue(new NewsToMail($news));
        }
    }
}
