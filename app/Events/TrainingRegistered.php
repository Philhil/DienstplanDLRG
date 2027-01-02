<?php

namespace App\Events;

use App\Training;
use Illuminate\Foundation\Events\Dispatchable;

/** Somebody registered for a training or was registered by an admin or training editor. */
class TrainingRegistered
{
    use Dispatchable;

    public $training;

    public function __construct(Training $training)
    {
        $this->training = $training;
    }
}
