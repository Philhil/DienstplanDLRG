<?php

namespace App\Jobs;

use App\NotificationSetting;
use App\Position;
use App\Push;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs as late as the mail App\Mail\PositionAssigned, and like there nothing is sent if the user does not have the position any more. */
class PushPositionAssigned implements ShouldQueue
{
    use Queueable;

    public $deleteWhenMissingModels = true;

    public function __construct(private Position $position, private $userId)
    {
    }

    public function handle()
    {
        if (Push::enabled() && $this->position->user_id == $this->userId) {
            $service = $this->position->service;
            Push::send(NotificationSetting::POSITION_ASSIGNED, $service->client, 'Du wurdest eingeteilt', Push::text($service),
                $service->id, [$this->userId], Push::anchor($service));
        }
    }
}
