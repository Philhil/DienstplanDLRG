<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Mail\UserDecline;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** An admin declines the request of an applicant: mail, history, and an account that was never used is deleted. */
class DeclineRequestTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private function apply(Client $client, User $user)
    {
        Client_user::create(['client_id' => $client->id, 'user_id' => $user->id]);
    }

    private function registered(Client $client)
    {
        $user = User::factory()->create(['first_name' => 'Nora', 'name' => 'Neu', 'currentclient_id' => $client->id]);
        $user->forceFill(['approved' => false])->save();
        $this->apply($client, $user);

        return $user;
    }

    private function decline(Client $client, User $user, $reason = null)
    {
        return $this->post('/client/' . $client->id . '/declineuser/' . $user->id, ['reason' => $reason]);
    }

    /** The only mail, as the queue builds it after the account may be gone. */
    private function mailTo($email)
    {
        $mails = Mail::queued(UserDecline::class)->values();
        $this->assertCount(1, $mails);
        $this->assertSame([$email], array_column($mails[0]->to, 'address'));

        return unserialize(serialize($mails[0]))->render();
    }

    public function test_new_account_without_another_client_is_deleted()
    {
        Mail::fake();
        $client = $this->makeClient('Zell');
        $admin = $this->makeMember($client, true, ['first_name' => 'Ada']);
        $user = $this->registered($client);
        $this->actingAs($admin)->get('/user')->assertSee('/declineuser/' . $user->id);

        $this->decline($client, $user, 'Bitte bei <b>Nord</b> melden')->assertRedirect('/user')->assertSessionHas('successmessage');
        $this->assertNull(User::find($user->id));
        $this->assertSame(0, Client_user::where('user_id', $user->id)->count());

        $html = $this->mailTo($user->email);
        foreach (['Hallo Nora', 'Zell', 'Bitte bei &lt;b&gt;Nord&lt;/b&gt; melden', 'Konto wurde gelöscht', route('register'), 'Ada'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $logs = ActivityLog::ofClient($client->id)->aboutUser($user->id)->orderBy('id')->get();
        $this->assertSame([ActivityLog::MEMBER_DECLINED, ActivityLog::USER_DELETED], $logs->pluck('action')->all());
        $this->assertSame([$admin->id, 'Bitte bei <b>Nord</b> melden'], [$logs[0]->actor_id, $logs[0]->reason]);
        $this->get('/activitylog')->assertOk()->assertSee('Aufnahme abgelehnt');
    }

    public function test_account_stays_with_another_client_or_if_it_was_approved_before()
    {
        [$client, $other] = [$this->makeClient('Zell'), $this->makeClient('Ahorn')];
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($other);
        $waiting = $this->registered($other);
        $former = User::factory()->create(['currentclient_id' => null]);

        foreach ([$member, $waiting, $former] as $user) {
            Mail::fake();
            $this->apply($client, $user);
            $this->actingAs($admin)->decline($client, $user)->assertRedirect('/user');
            $this->assertNotNull($user->fresh());
            $this->assertFalse(Client_user::where(['client_id' => $client->id, 'user_id' => $user->id])->exists());
            $html = $this->mailTo($user->email);
            $this->assertStringContainsString('Dein Konto bleibt bestehen', $html);
            $this->assertStringNotContainsString('Grund:', $html);
        }
        $this->assertTrue($member->isApprovedMemberOfClient($other->id));
    }

    public function test_account_locked_after_its_use_or_blocked_elsewhere_stays()
    {
        Mail::fake();
        [$client, $other] = [$this->makeClient('Zell'), $this->makeClient('Ahorn')];
        $admin = $this->makeMember($client, true);
        $blocked = $this->registered($other);
        Client_user::where('user_id', $blocked->id)->update(['blocked_at' => now()]);
        $this->apply($client, $blocked);
        $locked = $this->registered($client);
        ActivityLog::record(ActivityLog::USER_UPDATED, $other->id, $locked, ['approved' => ['old' => true, 'new' => false]], null, $admin);
        $helper = $this->registered($client); //locked before the history started
        $this->makePosition($this->makeService($other), $this->makeQualification($other, 'Bootsführer'))->forceFill(['user_id' => $helper->id])->save();

        foreach ([$blocked, $locked, $helper] as $user) {
            $this->actingAs($admin)->decline($client, $user)->assertSessionHas('successmessage');
            $this->assertNotNull($user->fresh());
        }
    }

    public function test_declined_applicants_do_not_count_as_members_who_left()
    {
        Mail::fake();
        $client = $this->makeClient('Zell');
        $admin = $this->makeMember($client, true);
        $this->actingAs($admin)->decline($client, $this->registered($client));
        $departures = new \ReflectionMethod(\App\Statistic::class, 'departures');
        $this->assertCount(0, $departures->invoke(new \App\Statistic($client)));
    }

    public function test_only_open_requests_of_the_own_client_can_be_declined()
    {
        Mail::fake();
        [$client, $other] = [$this->makeClient('Zell'), $this->makeClient('Ahorn')];
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $applicant = $this->registered($client);

        foreach ([$member, $this->makeMember($other, true)] as $user) {
            $this->actingAs($user)->decline($client, $applicant)->assertStatus(402);
        }
        $this->actingAs($admin)->decline($client, $member)->assertRedirect('/user')->assertSessionHasErrors('user');
        $this->decline($client, $this->makeMember($other))->assertNotFound();
        $this->assertTrue($member->isApprovedMemberOfClient($client->id));
        $this->assertNotNull($applicant->fresh());
        Mail::assertNothingQueued();
    }

    public function test_user_without_client_can_apply_again()
    {
        Mail::fake();
        $client = $this->makeClient('Zell');
        $this->makeMember($client, true);
        $user = User::factory()->create(['currentclient_id' => null]);

        $this->actingAs($user)->get('/service')->assertNotFound()->assertSee('Zell')->assertSee('/client/' . $client->id . '/apply');
        $this->post('/client/' . $client->id . '/apply')->assertRedirect();
        $this->assertTrue(Client_user::where(['client_id' => $client->id, 'user_id' => $user->id, 'approved' => 0])->exists());
        $this->get('/service')->assertNotFound()->assertSee('/client/' . $client->id . '/apply/revert');
        $this->post('/client/' . $client->id . '/apply/revert')->assertRedirect();
        $this->assertFalse(Client_user::where('user_id', $user->id)->exists());
    }
}
