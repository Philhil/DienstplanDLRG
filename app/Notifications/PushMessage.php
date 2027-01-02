<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** What public/sw.js shows. Sent by App\Jobs\SendPush. */
class PushMessage extends Notification
{
    /** After this time a device that was off does not get it any more. */
    const SECONDS_TO_LIVE = 3 * 24 * 60 * 60;

    /** @param  array  $message  title, body, tag, url */
    public function __construct(public array $message)
    {
    }

    public function via($notifiable)
    {
        return [WebPushChannel::class];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage())
            ->title($this->message['title'])
            ->body($this->message['body'])
            ->tag($this->message['tag'])
            ->data(['url' => $this->message['url']])
            ->options(['TTL' => self::SECONDS_TO_LIVE]);
    }
}
