<?php

namespace App\Mail;

use App\Client;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

/** The request for a client was declined. Keeps no User: the account may be deleted before the queue sends the mail. */
class UserDecline extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $email;
    public $name;
    public $firstName;
    public $canLogin;

    public function __construct(User $user, public Client $client, public ?string $reason, public bool $isDeleted, public string $declinedBy)
    {
        $this->email = $user->email;
        $this->name = $user->first_name . ' ' . $user->name;
        $this->firstName = $user->first_name;
        $this->canLogin = (bool) $user->approved;
    }

    public function build()
    {
        return $this->subject('Dienstplan: Anfrage abgelehnt')->view('email.user_declined')
            ->replyTo($this->client->mailReplyAddress, $this->client->mailSenderName);
    }
}
