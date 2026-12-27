<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Position;
use App\Qualification;
use App\Service;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Really builds and sends the mails: Mail::fake() would not notice an error in the mail or its PDF. */
class WeeklyServiceMailTest extends TestCase
{
    use RefreshDatabase;

    private $client;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array', 'queue.default' => 'sync']);

        $this->client = Client::create([
            'name' => 'Musterstadt', 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => true, 'mailinglistAddress' => null, 'mailSenderName' => 'Dienstplan',
            'mailReplyAddress' => 'reply@example.com',
        ]);
    }

    private function makeMember($email, $isAdmin = false, $approved = true)
    {
        $user = User::factory()->create(['email' => $email, 'approved' => true, 'currentclient_id' => $this->client->id]);
        $membership = Client_user::create(['client_id' => $this->client->id, 'user_id' => $user->id, 'isAdmin' => $isAdmin]);
        $membership->approved = $approved;
        $membership->save();
        return $user;
    }

    private function makeService()
    {
        $qualification = new Qualification(['name' => 'Wachführer', 'short' => 'WF', 'isservicedefault' => true, 'defaultcount' => 1]);
        $qualification->client_id = $this->client->id;
        $qualification->save();

        $service = new Service(['date' => Carbon::now()->addDays(3), 'comment' => 'Wachdienst', 'location' => 'Badesee']);
        $service->client_id = $this->client->id;
        $service->save();

        Position::create(['qualification_id' => $qualification->id, 'service_id' => $service->id, 'requiredposition' => true]);
    }

    /** One mail with the plan as PDF for each of the addresses, and no other mail. */
    private function assertPlanSentTo(array $addresses)
    {
        $recipients = [];
        foreach (app('mailer')->getSymfonyTransport()->messages() as $message) {
            $mail = $message->getOriginalMessage();
            $recipients[] = $mail->getTo()[0]->getAddress();
            $this->assertCount(1, $mail->getAttachments());
            $this->assertStringStartsWith('%PDF', $mail->getAttachments()[0]->getBody());
        }
        $this->assertEqualsCanonicalizing($addresses, $recipients);
    }

    public function test_weekly_mail_is_sent_with_the_plan_as_pdf()
    {
        $this->makeService();
        $this->makeMember('admin@example.com', true);
        $this->makeMember('mitglied@example.com');
        $this->makeMember('bewerber@example.com', false, false);

        $this->artisan('SendServicePDF')->assertExitCode(0);

        $this->assertPlanSentTo(['admin@example.com', 'mitglied@example.com']);
    }

    public function test_admin_sends_the_plan_manually()
    {
        $this->makeService();
        $admin = $this->makeMember('admin@example.com', true);
        $this->makeMember('mitglied@example.com');

        $this->actingAs($admin)->get('/sendServicePDF')->assertRedirect();

        $this->assertPlanSentTo(['admin@example.com', 'mitglied@example.com']);
    }

    public function test_no_weekly_mail_if_switched_off_or_without_services()
    {
        $this->makeMember('mitglied@example.com');
        $this->artisan('SendServicePDF')->assertExitCode(0);
        $this->assertPlanSentTo([]);

        $this->makeService();
        $this->client->update(['weeklyServiceviewEmail' => false]);
        $this->artisan('SendServicePDF')->assertExitCode(0);
        $this->assertPlanSentTo([]);
    }
}
