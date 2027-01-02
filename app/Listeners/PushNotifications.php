<?php

namespace App\Listeners;

use App\Events\NewPositioncandidature;
use App\Events\OnCreateNews;
use App\Events\OnCreateServiceInformation;
use App\Events\PositionAuthorized;
use App\Events\PositionLeft;
use App\Events\TrainingRegistered;
use App\Events\UserRegistered;
use App\Jobs\PushPositionAssigned;
use App\NotificationSetting;
use App\Push;
use App\Qualification_user;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\Events\NotificationFailed;

/** Push notifications about the same events as the mails. New services and trainings: App\Jobs\PushCreated. */
class PushNotifications
{
    public function subscribe()
    {
        return [
            PositionAuthorized::class => 'positionAssigned',
            OnCreateServiceInformation::class => 'serviceInformation',
            OnCreateNews::class => 'news',
            NewPositioncandidature::class => 'candidature',
            PositionLeft::class => 'positionLeft',
            UserRegistered::class => 'userRegistered',
            TrainingRegistered::class => 'trainingRegistered',
            NotificationFailed::class => 'failed',
        ];
    }

    public function positionAssigned(PositionAuthorized $event)
    {
        $position = $event->position;
        $userId = $position->user_id;
        if ($userId != Auth::id()) {
            Push::later(fn () => PushPositionAssigned::dispatch($position, $userId)->delay(now()->addMinutes(5)));
        }
    }

    public function serviceInformation(OnCreateServiceInformation $event)
    {
        $service = $event->service;
        Push::later(fn () => Push::send(NotificationSetting::SERVICE_INFORMATION, $service->client, 'Neue Information zu deinem Dienst',
            Push::text($service), $service->id, $service->assignpositions()->pluck('user_id'), Push::anchor($service)));
    }

    public function news(OnCreateNews $event)
    {
        $news = $event->news;
        Push::later(function () use ($news) {
            $qualifications = $news->qualifications()->pluck('qualifications.id');
            Push::send(NotificationSetting::NEWS, $news->client, 'News: ' . Str::limit($news->title, 100), $news->client->name, $news->id,
                $qualifications->isEmpty() ? null : Qualification_user::whereIn('qualification_id', $qualifications)->pluck('user_id')->unique());
        });
    }

    public function candidature(NewPositioncandidature $event)
    {
        $this->aboutService(NotificationSetting::POSITION_CANDIDATURE, 'Neue Meldung für einen Dienst', fn () => $event->positionCandidature->position);
    }

    public function positionLeft(PositionLeft $event)
    {
        $this->aboutService(NotificationSetting::POSITION_LEFT, 'Jemand hat sich ausgetragen', fn () => $event->position);
    }

    private function aboutService($type, $title, callable $position)
    {
        Push::later(function () use ($type, $title, $position) {
            $service = $position()->service;
            Push::send($type, $service->client, $title, Push::text($service), $service->id, null, Push::anchor($service));
        });
    }

    public function userRegistered(UserRegistered $event)
    {
        $client = $event->client;
        Push::later(fn () => Push::send(NotificationSetting::USER_REGISTERED, $client, 'Neue Registrierung', $client->name, $client->id));
    }

    public function trainingRegistered(TrainingRegistered $event)
    {
        $training = $event->training;
        Push::later(fn () => Push::send(NotificationSetting::TRAINING_REGISTERED, $training->client, 'Neue Anmeldung zu einer Fortbildung',
            Push::text($training), $training->id, null, Push::anchor($training)));
    }

    /** Without the address of the device, whoever knows it could misuse it. Expired devices are normal and have been deleted. */
    public function failed(NotificationFailed $event)
    {
        if (!$event->report->isSubscriptionExpired()) {
            Log::warning('Push notification refused by ' . $event->report->getRequest()->getUri()->getHost()
                . ', status ' . ($event->report->getResponse()?->getStatusCode() ?? 'none'));
        }
    }
}
