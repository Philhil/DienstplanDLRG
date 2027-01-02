<?php

namespace App\Listeners;

use App\Mail\NewsToMail;
use App\Mail\ServiceInformationMail;
use App\NotificationSetting;
use App\Service;
use App\ServiceInformation;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class OnCreateServiceInformation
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
     * @param  OnCreateServiceInformation
     * @return void
     */
    public function handle(\App\Events\OnCreateServiceInformation $event)
    {
        
        $service = $event->service;
        $serviceInformation = $event->serviceInformation;
        foreach ($service->assignpositions()->whereHas('user', fn ($query) => $query->wantsMail(NotificationSetting::SERVICE_INFORMATION))->get() as $position) {
            //a blocked member stays assigned until an admin changes it, but gets no mails
            if ($position->user->clientUserOf($service->client_id)?->isBlocked()) {
                continue;
            }
            Mail::to($position->user->email)->queue(new ServiceInformationMail($serviceInformation, $position));
        }
    }
}
