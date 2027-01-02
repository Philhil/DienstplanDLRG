<?php

namespace App\Mail;

use App\NotificationSetting;
use App\Position;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class PositionAssigned extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** The position can be deleted before the mail is sent, then there is nothing to send. */
    public $deleteWhenMissingModels = true;

    protected $position;
    protected $servicepositions;
    protected $authorizedby;
    protected $user_id_original;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(Position $position, $authorizedby, $user_id)
    {
        $this->position = $position;
        $this->authorizedby = $authorizedby;
        $this->user_id_original = $user_id;
    }

    /** The mail is sent later, there is nothing to send if the user does not have the position any more. */
    public function send($mailer)
    {
        if ($this->position->user_id === null || $this->position->user_id != $this->user_id_original) {
            return null;
        }
        //a blocked member can stay assigned, but gets no mails
        if ($this->position->user->clientUserOf($this->position->getClientId())?->isBlocked()) {
            return null;
        }
        //switched off, maybe while the mail was waiting
        if (!$this->position->user()->wantsMail(NotificationSetting::POSITION_ASSIGNED)->exists()) {
            return null;
        }

        return parent::send($mailer);
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $client = $this->position->service()->first()->client()->first();
        $service = $this->position->service()->first();
        $this->servicepositions = $this->position->service->positions()->whereNotNull('user_id')->with('user')->with('qualification')->get();
        $serviceInformation = $this->position->service()->first()->serviceInformation()->first();
        $informedby = null;
        if($serviceInformation != null){
            $informedby = $serviceInformation->user()->first();
        }

        if (!empty($service->dateEnd)) {
            $start = new \Eluceo\iCal\Domain\ValueObject\DateTime(new \DateTime($service->date->toDateTimeString()), true);
            $end = new \Eluceo\iCal\Domain\ValueObject\DateTime(new \DateTime($service->dateEnd->toDateTimeString()), true);
            $occurrence = new \Eluceo\iCal\Domain\ValueObject\TimeSpan($start, $end);
        }
        else {
            $date = new \Eluceo\iCal\Domain\ValueObject\Date(new \DateTimeImmutable($service->date->toDateString()));
            $occurrence = new \Eluceo\iCal\Domain\ValueObject\SingleDay($date);
        }

        $vEvent = new \Eluceo\iCal\Domain\Entity\Event();
        $vEvent->setOccurrence($occurrence);
        $vEvent->setSummary('Wachdienst');
        if(!empty($service->comment)) {
            $vEvent->setDescription($service->comment);
        }
        if (!empty($service->location)) {
            $vEvent->setLocation((new \Eluceo\iCal\Domain\ValueObject\Location($service->location, $service->location)));
        }
        $vCalendar = new \Eluceo\iCal\Domain\Entity\Calendar([$vEvent]);
        $iCalendarComponent = (new \Eluceo\iCal\Presentation\Factory\CalendarFactory())->createCalendar($vCalendar);

        return $this->subject('Dienstplan📟: Dienst zugewiesen')->view('email.position')->with([
            'position' => $this->position,
            'servicepositions' => $this->servicepositions,
            'authorizedby' => $this->authorizedby,
            'serviceInformation' => $serviceInformation,
            'informedby' => $informedby
        ])->replyTo($client->mailReplyAddress, $client->mailSenderName)
        ->attachData(((string) $iCalendarComponent), 'dienst'.$service->date->toDateString().'.ics', [
            'mime' => 'text/calendar;charset=UTF-8;method=REQUEST',
        ]);
    }
}
