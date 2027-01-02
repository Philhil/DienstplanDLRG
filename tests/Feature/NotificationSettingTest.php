<?php

namespace Tests\Feature;

use App\Client_user;
use App\Events\PositionLeft;
use App\Events\UserRegistered;
use App\Mail\NewsToMail;
use App\Mail\PositionAssigned;
use App\Mail\PositionCandidatureMail;
use App\Mail\PositionLeftMail;
use App\Mail\QualificationAssignedMail;
use App\Mail\ServiceInformationMail;
use App\Mail\TrainingToMail;
use App\Mail\UserApprove;
use App\Mail\UserRegister;
use App\Mail\WachplanToMail;
use App\News;
use App\NotificationSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Everybody chooses in the own profile which notifications arrive by mail. */
class NotificationSettingTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private $client;
    private $admin;
    private $member;

    private function prepare()
    {
        $this->client = $this->makeClient('Musterstadt');
        $this->admin = $this->makeMember($this->client, true);
        $this->member = $this->makeMember($this->client);
    }

    private function switchOff($user, ...$types)
    {
        foreach ($types as $type) {
            NotificationSetting::create(['user_id' => $user->id, 'type' => $type, 'channel' => 'mail', 'enabled' => false]);
        }
    }

    private function save($user, array $choices)
    {
        return $this->actingAs($user)->post('/user/notifications', ['mail' => $choices]);
    }

    private function stored($user)
    {
        return NotificationSetting::where('user_id', $user->id)->orderBy('type')->pluck('enabled', 'type')->all();
    }

    private function assertQueuedTo($class, array $users)
    {
        $this->assertEqualsCanonicalizing(array_column($users, 'email'), Mail::queued($class)->map(fn ($mail) => $mail->to[0]['address'])->values()->all(), $class);
    }

    public function test_only_choices_that_differ_from_the_default_are_stored()
    {
        $this->prepare();
        $this->save($this->member, ['news' => 0, 'position_assigned' => 1])->assertRedirect('/user/' . $this->member->id);
        $this->assertSame(['news' => false], $this->stored($this->member));
        $this->assertSame([], $this->stored($this->admin));
        $this->get('/user/' . $this->member->id)->assertOk()
            ->assertSee('name="mail[position_assigned]" value="1" checked', false)
            ->assertDontSee('name="mail[news]" value="1" checked', false);

        $this->save($this->member, ['news' => 0]);
        $this->assertSame(['news' => false], $this->stored($this->member));
        $this->save($this->member, ['news' => 1]);
        $this->assertSame([], $this->stored($this->member));
    }

    public function test_unknown_and_hidden_types_are_ignored()
    {
        $this->prepare();
        $this->switchOff($this->member, 'user_registered');
        $this->save($this->member, ['user_registered' => 1, 'position_candidature' => 0, 'training' => 0, 'user_approve' => 0])->assertRedirect();
        $this->assertSame(['user_registered' => false], $this->stored($this->member));
        $this->save($this->member, ['news' => 'x'])->assertSessionHasErrors('mail.news');
    }

    public function test_visible_types_depend_on_all_active_clients()
    {
        $this->prepare();
        $types = fn () => array_merge(...array_values(NotificationSetting::visibleTypes($this->member)));
        $basic = ['position_assigned', 'service_information', 'news', 'weekly_plan', 'qualification_assigned'];
        $this->assertSame($basic, $types());

        $other = $this->makeClient('B');
        $other->update(['module_training' => true, 'leaveServiceAllowed' => true]);
        $membership = Client_user::create(['client_id' => $other->id, 'user_id' => $this->member->id, 'isAdmin' => true]);
        $this->assertSame($basic, $types()); //only applied

        $membership->forceFill(['approved' => true])->save();
        $this->assertSame(['position_assigned', 'service_information', 'news', 'training', 'weekly_plan', 'qualification_assigned',
            'position_candidature', 'user_registered', 'position_left'], $types());

        $other->update(['leaveServiceAllowed' => false]);
        $this->client->update(['leaveServiceAllowed' => true]); //only a member there
        $this->assertNotContains('position_left', $types());

        $membership->block();
        $this->assertSame($basic, $types());
    }

    public function test_card_is_only_in_the_own_profile()
    {
        $this->prepare();
        $this->client->update(['isMailinglistCommunication' => true, 'mailinglistAddress' => 'liste@example.com']);
        $this->actingAs($this->admin)->get('/user/' . $this->admin->id)->assertOk()
            ->assertSeeInOrder(['Benachrichtigungen', 'Musterstadt: News', 'Für mich', 'Als Admin']);
        $this->get('/user/' . $this->member->id)->assertOk()->assertDontSee('Benachrichtigungen');
        $this->actingAs($this->member)->get('/user/' . $this->member->id)->assertOk()->assertSee('Für mich')->assertDontSee('Als Admin');
    }

    public function test_not_in_demo_mode()
    {
        $this->prepare();
        $_SERVER['IS_DEMO'] = 'true';
        $this->save($this->member, ['news' => 0])->assertStatus(402);
        $this->assertSame([], $this->stored($this->member));
    }

    public function test_mails_to_members_respect_the_choice()
    {
        $this->prepare();
        Mail::fake();
        $this->client->update(['weeklyServiceviewEmail' => true]);
        $this->switchOff($this->member, 'news', 'training', 'weekly_plan', 'service_information', 'qualification_assigned');
        $qualification = $this->makeQualification($this->client, 'Bootsführer');
        $service = $this->makeService($this->client);
        foreach ([$this->admin, $this->member] as $user) {
            $this->makePosition($service, $qualification, ['user_id' => $user->id]);
        }
        $this->makeTraining($this->client, ['sendbydatetime' => now()->subHour()]);

        $this->artisan('SendTrainingInfo');
        $this->assertQueuedTo(TrainingToMail::class, [$this->admin]);
        $this->artisan('SendServicePDF');
        $this->assertQueuedTo(WachplanToMail::class, [$this->admin]);
        $this->actingAs($this->admin)->post('/sendServicePDF')->assertRedirect();
        $this->assertQueuedTo(WachplanToMail::class, [$this->admin, $this->admin]);
        $this->post('/news', ['title' => 'Titel', 'content' => 'Text'])->assertRedirect();
        $this->assertQueuedTo(NewsToMail::class, [$this->admin]);
        $this->post('/service/' . $service->id . '/inform/store', ['content' => 'Text'])->assertRedirect();
        $this->assertQueuedTo(ServiceInformationMail::class, [$this->admin]);
        foreach ([$this->admin, $this->member] as $user) {
            $this->post('/qualification_user/create', ['user_id' => $user->id, 'qualification_id' => $qualification->id])->assertOk();
        }
        $this->assertQueuedTo(QualificationAssignedMail::class, [$this->admin]);
    }

    public function test_mails_to_admins_respect_the_choice()
    {
        $this->prepare();
        Mail::fake();
        $second = $this->makeMember($this->client, true);
        $this->switchOff($second, 'position_candidature', 'user_registered', 'position_left');
        $qualification = $this->makeQualification($this->client, 'Bootsführer');
        $this->qualify($this->member, $qualification);
        $position = $this->makePosition($this->makeService($this->client), $qualification);

        $this->actingAs($this->member)->post('/position/' . $position->id . '/subscribe')->assertSuccessful();
        $this->assertQueuedTo(PositionCandidatureMail::class, [$this->admin]);
        event(new UserRegistered($this->member, $this->client));
        $this->assertQueuedTo(UserRegister::class, [$this->admin]);
        event(new PositionLeft($position, $this->member));
        $this->assertQueuedTo(PositionLeftMail::class, [$this->admin]);
    }

    public function test_assigned_position_is_decided_when_the_mail_is_sent()
    {
        $this->prepare();
        config(['mail.default' => 'array']);
        $position = $this->makePosition($this->makeService($this->client), $this->makeQualification($this->client, 'Bootsführer'), ['user_id' => $this->member->id]);
        $mail = new PositionAssigned($position, $this->admin, $this->member->id);
        $this->switchOff($this->member, 'position_assigned');
        Mail::to($this->member)->sendNow($mail);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());

        NotificationSetting::query()->delete();
        Mail::to($this->member)->sendNow($mail);
        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_mailing_list_is_used_as_before_but_not_for_a_qualification()
    {
        $this->prepare();
        $this->client->update(['isMailinglistCommunication' => true, 'mailinglistAddress' => 'liste@example.com']);
        $qualification = $this->makeQualification($this->client, 'Bootsführer');
        $this->qualify($this->admin, $qualification);
        $this->qualify($this->member, $qualification);
        $this->switchOff($this->member, 'news');

        $this->assertSame(['liste@example.com'], News::mailAddresses($this->client, [])->all());
        $this->assertSame([$this->admin->email], News::mailAddresses($this->client, [$qualification->id])->all());
    }

    public function test_approval_is_always_sent()
    {
        $this->prepare();
        Mail::fake();
        $this->switchOff($this->member, ...array_keys(NotificationSetting::LABELS));
        event(new \App\Events\UserApproved($this->member, $this->client, $this->admin));
        $this->assertQueuedTo(UserApprove::class, [$this->member]);
    }
}
