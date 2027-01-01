<?php

namespace App\Listeners;

use Illuminate\Auth\Events\PasswordReset;

class RevokeMcpConnections
{
    /**
     * A new password also ends the access of all connected AI assistants.
     *
     * @param  PasswordReset  $event
     * @return void
     */
    public function handle(PasswordReset $event)
    {
        $event->user->revokeMcpConnections();
    }
}
