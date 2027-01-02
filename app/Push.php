<?php

namespace App;

use App\Jobs\SendPush;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Minishlink\WebPush\WebPush;
use Psr\Log\NullLogger;

/** Push notifications to the devices of the users. They never contain names of persons, free text or comments. */
class Push
{
    /** The page that a notification opens. */
    const PAGES = [
        NotificationSetting::POSITION_ASSIGNED => 'service.index',
        NotificationSetting::SERVICE_INFORMATION => 'service.index',
        NotificationSetting::SERVICE_CREATED => 'service.index',
        NotificationSetting::NEWS => 'news.index',
        NotificationSetting::TRAINING => 'training.index',
        NotificationSetting::TRAINING_REGISTERED => 'training.index',
        NotificationSetting::POSITION_CANDIDATURE => 'position.list_notAuthorized',
        NotificationSetting::USER_REGISTERED => 'user.index',
        NotificationSetting::POSITION_LEFT => 'service.index',
    ];

    /** Types that only members with this right in the client get. */
    const RIGHTS = [
        NotificationSetting::TRAINING_REGISTERED => 'isTrainingEditor',
        NotificationSetting::POSITION_CANDIDATURE => 'isAdmin',
        NotificationSetting::USER_REGISTERED => 'isAdmin',
        NotificationSetting::POSITION_LEFT => 'isAdmin',
    ];

    /** One job sends to this many devices. All of them together must not take longer than the 60 seconds a job has. */
    const DEVICES_PER_JOB = 10;
    const SECONDS_PER_DEVICE = 5;

    public static function enabled()
    {
        return !env("IS_DEMO", false) && config('webpush.vapid.public_key') && config('webpush.vapid.private_key');
    }

    /**
     * Replaces the one of the package: it ignores the timeout, and without a logger it stops with an error
     * if PHP has neither GMP nor BCMath, which only make it faster.
     */
    public static function webPush()
    {
        $keys = config('webpush.vapid');
        $client = new HttpClient([
            'handler' => Http::buildHandlerStack(), //with Http::fake() of the tests
            'timeout' => self::SECONDS_PER_DEVICE,
            'connect_timeout' => 3,
        ]);

        return (new WebPush(['VAPID' => ['subject' => config('app.url'), 'publicKey' => $keys['public_key'], 'privateKey' => $keys['private_key']]],
            [], $client, new HttpFactory(), new HttpFactory(), null, new NullLogger()))->setReuseVAPIDHeaders(true);
    }

    /** Runs when everything is saved. An error must neither stop the request nor the mails. */
    public static function later(callable $callback)
    {
        if (self::enabled()) {
            DB::afterCommit(fn () => rescue($callback));
        }
    }

    /** Members of the client who may get this notification at the moment and want it. */
    public static function recipients($type, Client $client)
    {
        $possible = match ($type) {
            NotificationSetting::TRAINING, NotificationSetting::TRAINING_REGISTERED => $client->module_training,
            NotificationSetting::POSITION_LEFT => $client->leaveServiceAllowed,
            default => true,
        };

        return User::where('users.approved', true)->wants($type, NotificationSetting::PUSH)
            ->whereHas('client_user', fn ($query) => $query->where(['client_id' => $client->id, 'approved' => true])->whereNull('blocked_at')
                ->when(self::RIGHTS[$type] ?? null, fn ($query, $right) => $query->where($right, true)))
            ->when(!$possible, fn ($query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Sends to the recipients through the queue, never to the user who is logged in: he did it himself.
     *
     * @param  string  $about  a newer notification of the same type about the same thing replaces the older one
     * @param  iterable|null  $userIds  only these users
     * @param  string  $anchor  place on the page
     */
    public static function send($type, Client $client, $title, $body, $about, $userIds = null, $anchor = '')
    {
        $users = self::recipients($type, $client)
            ->when($userIds !== null, fn ($query) => $query->whereIn('users.id', $userIds))
            ->when(Auth::id(), fn ($query, $id) => $query->where('users.id', '!=', $id));

        $message = [
            'title' => $title,
            'body' => $body,
            'tag' => $type . '-' . $about,
            'url' => route('push.open', [$client->id, $type], false) . ($anchor ? '#' . $anchor : ''),
        ];
        foreach (PushSubscription::whereIn('user_id', $users->select('users.id'))->pluck('id')->chunk(self::DEVICES_PER_JOB) as $devices) {
            SendPush::dispatch($type, $client, $devices->values()->all(), $message);
        }
    }

    /**
     * New services or trainings, one notification per user. Only those count that have a free position for a qualification of the user.
     *
     * @param  Collection  $items  services or trainings of the client
     * @param  array  $creators  id of the item => id of the user who created it
     */
    public static function announce($type, Client $client, Collection $items, array $creators = [])
    {
        $items->loadMissing('positions');
        $qualifications = $items->mapWithKeys(fn ($item) => [$item->id => $item->positions->whereNull('user_id')->pluck('qualification_id')->unique()->all()]);
        $assigned = $items->mapWithKeys(fn ($item) => [$item->id => $item->positions->pluck('user_id')->filter()->all()]);

        $messages = [];
        $users = Qualification_user::whereIn('qualification_id', $qualifications->flatten()->unique())
            ->whereIn('user_id', self::recipients($type, $client)->has('pushSubscriptions')->select('users.id'))
            ->get(['user_id', 'qualification_id'])->groupBy('user_id');
        foreach ($users as $userId => $own) {
            $own = $own->pluck('qualification_id')->all();
            $fitting = $items->filter(fn ($item) => ($creators[$item->id] ?? null) != $userId
                && !in_array($userId, $assigned[$item->id]) && array_intersect($own, $qualifications[$item->id]));
            if ($fitting->isNotEmpty()) {
                $messages[$fitting->count() == 1 ? 'id' . $fitting->first()->id : $fitting->count()][] = $userId;
            }
        }

        $isService = $type == NotificationSetting::SERVICE_CREATED;
        foreach ($messages as $key => $userIds) {
            $item = is_string($key) ? $items->firstWhere('id', substr($key, 2)) : null;
            self::send($type, $client,
                $item ? ($isService ? 'Neuer Dienst' : 'Neue Fortbildung') : $key . ($isService ? ' neue Dienste' : ' neue Fortbildungen'),
                $item ? self::text($item) : $client->name,
                //several notifications about new services can arrive one after the other, none replaces the other
                $item ? $item->id : Str::random(8), $userIds, $item ? self::anchor($item) : '');
        }
    }

    /** Kind, date and client of a service or training. */
    public static function text($item)
    {
        return ($item instanceof Service ? 'Dienst' : 'Fortbildung') . ' am ' . $item->date->format('d.m.Y') . ', ' . $item->client->name;
    }

    /** The place of a service or training in its list. */
    public static function anchor($item)
    {
        return ($item instanceof Service ? 'service' : 'training') . $item->id;
    }
}
