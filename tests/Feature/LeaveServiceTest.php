<?php

namespace Tests\Feature;

use App\Client_user;
use App\Mail\PositionLeftMail;
use App\Position;
use App\Qualification;
use App\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Users remove themselves from a service (#63). */
class LeaveServiceTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $client;
    private $admin;
    private $user;
    private $service;
    private $position;

    /** A service at 10:00 in some days, the user is assigned. It is 12:00 now. */
    private function prepare($inDays, array $settings = ['leaveServiceAllowed' => true])
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::today()->setTime(12, 0));
        $this->client = $this->makeClient('A');
        $this->client->update($settings);
        $this->admin = $this->makeMember($this->client, true);
        $this->user = $this->makeMember($this->client);

        $qualification = (new Qualification())->forceFill(['client_id' => $this->client->id, 'name' => 'Wachführer', 'short' => 'WF']);
        $qualification->save();
        $this->service = (new Service())->forceFill(['client_id' => $this->client->id, 'date' => Carbon::today()->addDays($inDays)->setTime(10, 0), 'comment' => 'Seewache']);
        $this->service->save();
        $this->position = (new Position())->forceFill(['service_id' => $this->service->id, 'qualification_id' => $qualification->id, 'user_id' => $this->user->id, 'requiredposition' => false, 'comment' => '']);
        $this->position->save();
    }

    private function leave($user, $status)
    {
        $this->actingAs($user->fresh())->post('/position/' . $this->position->id . '/leave')->assertStatus($status);
        $this->assertSame($status == 200 ? null : $this->user->id, $this->position->fresh()->user_id);
        if ($status != 200) {
            Mail::assertNothingQueued();
        }
    }

    public function test_is_off_by_default()
    {
        $this->prepare(30, []);

        $this->actingAs($this->user)->get('/service')->assertDontSee('btn-leave" positionid="' . $this->position->id . '"', false);
        $this->leave($this->user, 402);
    }

    public function test_on_the_last_day_the_position_becomes_free_and_the_admins_get_a_mail()
    {
        $this->prepare(14);

        $this->actingAs($this->user)->get('/service')->assertSee('btn-leave" positionid="' . $this->position->id . '"', false);
        $this->actingAs($this->user)->get('/myactivities')->assertSee('btn-leave" positionid="' . $this->position->id . '"', false);
        $this->leave($this->user, 200);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(PositionLeftMail::class, function ($mail) {
            $mail->assertSeeInHtml($this->user->name);
            $mail->assertSeeInHtml('Seewache');
            $mail->assertSeeInHtml('Wachführer');
            return $mail->hasTo($this->admin->email);
        });
    }

    public function test_too_late_shows_only_a_hint()
    {
        $this->prepare(13);

        $this->actingAs($this->user)->get('/service')->assertDontSee('btn-leave" positionid="' . $this->position->id . '"', false)
            ->assertSee('Austragen war bis ' . Carbon::yesterday()->format('d.m.Y'));
        $this->actingAs($this->user)->get('/myactivities')->assertDontSee('btn-leave" positionid', false)->assertDontSee('Austragen war bis');
        $this->leave($this->user, 402);
    }

    public function test_zero_days_means_until_the_start()
    {
        $this->prepare(0, ['leaveServiceAllowed' => true, 'leaveServiceDays' => 0]);
        $this->leave($this->user, 402); //has begun at 10:00

        $this->service->update(['date' => Carbon::today()->setTime(13, 0)]);
        $this->leave($this->user, 200);
    }

    public function test_not_out_of_a_finalized_service()
    {
        $this->prepare(14);
        $this->service->forceFill(['finalized_at' => now()])->save();

        $this->leave($this->user, 402);
    }

    public function test_not_for_another_user_or_in_another_client()
    {
        $this->prepare(30);
        $this->leave($this->makeMember($this->client), 402);
        $this->leave($this->admin, 402);

        //member of both, but the other client is selected
        $other = $this->makeClient('B');
        Client_user::create(['client_id' => $other->id, 'user_id' => $this->user->id])->forceFill(['approved' => true])->save();
        $this->user->update(['currentclient_id' => $other->id]);
        $this->leave($this->user, 402);
    }

    public function test_admin_saves_the_settings()
    {
        $this->prepare(30, []);
        $form = ['name' => 'A', 'seasonStart' => '01.01', 'mailSenderName' => 'Dienstplan', 'mailReplyAddress' => 'a@example.com',
            'defaultServiceStart' => '09:00', 'defaultServiceEnd' => '18:00'];
        $save = fn ($data) => $this->actingAs($this->admin)->put('/client/' . $this->client->id, $form + $data);

        $save(['leaveServiceAllowed' => '1', 'leaveServiceDays' => '366'])->assertSessionHasErrors('leaveServiceDays');
        $save(['leaveServiceAllowed' => '1', 'leaveServiceDays' => '14'])->assertSessionHasNoErrors();
        $this->assertSame([true, 14], array_values($this->client->fresh()->only(['leaveServiceAllowed', 'leaveServiceDays'])));

        $save(['leaveServiceDays' => '14']);
        $this->assertFalse($this->client->fresh()->leaveServiceAllowed);
    }
}
