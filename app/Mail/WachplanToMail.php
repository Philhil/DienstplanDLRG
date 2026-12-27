<?php

namespace App\Mail;

use Barryvdh\DomPDF\Facade\Pdf as PDF;
use App\Client;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class WachplanToMail extends Mailable
{
    use Queueable, SerializesModels;

    protected $client;
    protected $content = 'all';

    /**
     * Create a new message instance.
     *
     * @param  string  $content  key of Client::WEEKLY_CONTENTS
     * @return void
     */
    public function __construct(Client $client, $content = 'all')
    {
        $this->client = $client;
        $this->content = $content;
    }

    /** The mail waits in the queue, by then the last open position may be taken: then nothing is sent. */
    public function send($mailer)
    {
        return $this->services()->exists() ? parent::send($mailer) : null;
    }

    /** All services of the next 2 months that belong into the mail. */
    private function services()
    {
        return $this->client->servicesForMail(Carbon::today()->addMonth(2), $this->content);
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $tableheader = $this->client->Qualifications()->where('isservicedefault', true)->get();
        $services = $this->services()->with('positions.qualification')->get();

        if (count($services) > 0)
        {
            $pdf = PDF::loadView('email.serviceslist', ['services'=>$services, 'tableheader'=>$tableheader, 'client' => $this->client])->setPaper('a3', 'landscape');

            return $this->subject('Dienstplan🚑')->view('email.serviceslist_text', ['client' => $this->client, 'content' => $this->content])
                ->replyTo($this->client->mailReplyAddress, $this->client->mailSenderName)
                ->attachData($pdf->output(), 'Dienstplan'.Carbon::now()->format('Ymd').'.pdf');
        }
    }
}
