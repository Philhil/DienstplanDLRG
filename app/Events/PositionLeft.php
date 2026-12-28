<?php

namespace App\Events;

use App\Position;
use App\User;
use Illuminate\Foundation\Events\Dispatchable;

class PositionLeft
{
    use Dispatchable;

    public $position;
    public $user;

    /**
     * @param  Position  $position  the position that is free again
     * @param  User  $user  who had the position before
     */
    public function __construct(Position $position, User $user)
    {
        $this->position = $position;
        $this->user = $user;
    }
}
