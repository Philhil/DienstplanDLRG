<?php

namespace App\Mail;

use App\Client;
use App\Position;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldQueue;

class PositionLeftMail extends Mailable implements ShouldQueue
{
    use Queueable;

    protected $position;
    protected $user;
    protected $client;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(Position $position, User $user, Client $client)
    {
        $this->position = $position->loadMissing('service', 'qualification');
        $this->user = $user;
        $this->client = $client;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Dienstplan👮: Helfer hat sich ausgetragen')->view('email.position_left')
            ->with([
                'position' => $this->position,
                'user' => $this->user,
            ])->replyTo($this->client->mailReplyAddress, $this->client->mailSenderName);
    }
}
