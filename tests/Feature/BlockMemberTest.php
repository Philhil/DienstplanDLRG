<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\News;
use App\PositionCandidature;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** An admin blocks a member in the own client: no access, no mails, not in the lists, but the name stays in the services. */
class BlockMemberTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private function url(Client $client, User $user, $action = 'block')
    {
        return '/client/' . $client->id . '/' . $action . 'user/' . $user->id;
    }

    private function membership(Client $client, User $user)
    {
        return Client_user::where(['client_id' => $client->id, 'user_id' => $user->id])->first();
    }

    private function joinClient(Client $client, User $user)
    {
        $membership = Client_user::create(['client_id' => $client->id, 'user_id' => $user->id]);
        $membership->forceFill(['approved' => true])->save();
    }

    public function test_admin_blocks_and_unblocks_a_member_with_entries_in_the_history()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client, true, ['first_name' => 'Gesa', 'name' => 'Sperrt']);
        $this->joinClient($other, $member);

        $this->actingAs($admin)->post($this->url($client, $member), ['reason' => 'Ausgetreten'])->assertRedirect('/user');
        $this->assertFalse($member->isApprovedMemberOfClient($client->id));
        $this->assertTrue($member->isApprovedMemberOfClient($other->id));
        $page = $this->get('/user')->assertOk()->assertSee('Gesperrte Benutzer (1)')->assertSee($this->url($client, $member, 'unblock'));
        $this->assertFalse($page->viewData('users')->contains('id', $member->id));

        $this->post($this->url($client, $member, 'unblock'))->assertRedirect('/user');
        $this->assertTrue($member->isApprovedMemberOfClient($client->id));
        $this->assertEquals(1, $this->membership($client, $member)->isAdmin);

        $logs = ActivityLog::ofClient($client->id)->aboutUser($member->id)->orderBy('id')->get();
        $this->assertSame([ActivityLog::MEMBER_BLOCKED, ActivityLog::MEMBER_UNBLOCKED], $logs->pluck('action')->all());
        $this->assertSame([$admin->id, 'Ausgetreten'], [$logs[0]->actor_id, $logs[0]->reason]);
        $this->assertSame(0, ActivityLog::ofClient($other->id)->count());
    }

    public function test_only_admins_of_the_client_and_superadmins_block()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $foreignAdmin = $this->makeMember($other, true);
        $superadmin = $this->makeMember($other, false, ['role' => 'admin']);
        $this->joinClient($client, $superadmin);

        foreach ([$member, $foreignAdmin] as $user) {
            $this->actingAs($user)->post($this->url($client, $admin))->assertStatus(402);
        }
        $this->actingAs($admin)->post($this->url($client, $admin))->assertStatus(402);
        $this->actingAs($admin)->post($this->url($client, $superadmin))->assertStatus(402);
        $this->actingAs($superadmin)->post($this->url($client, $member))->assertRedirect();
        $this->assertSame([$member->id], Client_user::whereNotNull('blocked_at')->pluck('user_id')->all());
        $this->actingAs($foreignAdmin)->post($this->url($client, $member, 'unblock'))->assertStatus(402);
    }

    public function test_blocked_member_cannot_come_back_alone()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $this->joinClient($other, $member);
        $this->actingAs($admin)->post($this->url($client, $member));

        //the approval of applicants does not lift the block
        $this->post('/user/approve/' . $member->id)->assertStatus(402);

        $this->actingAs($member->fresh())->get('/clientapply')->assertOk()->assertSee('Gesperrt')->assertDontSee('/client/' . $client->id . '/apply');
        $this->post('/client/' . $client->id . '/apply/revert');
        $this->post('/client/' . $client->id . '/apply');
        $this->assertTrue($this->membership($client, $member)->isBlocked());
        $this->assertEquals($other->id, $member->fresh()->currentclient_id);

        $member->forceFill(['currentclient_id' => $client->id])->save();
        $this->membership($other, $member)->delete();
        $this->actingAs($member->fresh())->get('/service')->assertNotFound();
    }

    public function test_admin_cannot_lift_the_lock_of_an_account()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $locked = $this->makeMember($client, false, ['approved' => false]);

        $this->actingAs($admin)->post('/user/approve/' . $locked->id)->assertRedirect('/user');
        $this->assertEquals(0, $locked->fresh()->approved);
    }

    public function test_blocked_member_cannot_remove_the_own_past_from_another_client()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        $admin = $this->makeMember($client, true, ['role' => 'admin']);
        $member = $this->makeMember($other);
        $this->joinClient($client, $member);
        $guard = $this->makeQualification($client, 'Wache');
        $training = $this->makeTraining($client, ['date' => now()->subDays(3)]);
        $position = $this->makePosition($training, $guard);
        $participation = $this->make(\App\Training_user::class, ['user_id' => $member->id, 'training_id' => $training->id, 'position_id' => $position->id]);
        $this->membership($client, $member)->forceFill(['approved' => false, 'blocked_at' => now()])->save();

        $this->actingAs($member)->delete('/training/training_user/' . $participation->id . '/delete')->assertStatus(402);
        $this->post('/position/' . $position->id . '/unsubscribe')->assertStatus(402);
        $this->assertNotNull($participation->fresh());

        $this->actingAs($admin)->get('/superadmin/user')->assertOk()->assertSee('Gesperrt in A');
        $this->get('/position/' . $position->id . '/position_user')->assertStatus(402); //module is off
        $client->forceFill(['module_training' => true])->save();
        $this->get('/position/' . $position->id . '/position_user')->assertOk()->assertSee('user_id="' . $member->id . '"', false);
        $this->delete('/training/training_user/' . $participation->id . '/delete')->assertRedirect();
        $this->assertNull($participation->fresh());
    }

    public function test_survey_counts_missing_votes_only_of_members()
    {
        $client = $this->makeClient('A');
        $client->forceFill(['module_survey' => true])->save();
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $survey = $this->make(\App\Survey::class, ['client_id' => $client->id, 'title' => 'Frage', 'content' => 'Text']);
        $this->make(\App\Survey_user::class, ['survey_id' => $survey->id, 'user_id' => $member->id, 'vote' => true]);
        $this->membership($client, $member)->forceFill(['approved' => false, 'blocked_at' => now()])->save();

        $page = $this->actingAs($admin)->get('/survey/' . $survey->id)->assertOk();
        $this->assertSame([1, 1], [$page->viewData('countNoVote'), $page->viewData('countAccept')]);
    }

    public function test_statistic_keeps_what_a_blocked_member_did()
    {
        $client = $this->makeClient('A');
        [$member, $idle] = [$this->makeMember($client), $this->makeMember($client)];
        $this->makePosition($this->makeService($client, ['date' => now()->subDays(3)]), $this->makeQualification($client, 'Wache'), ['user_id' => $member->id]);
        foreach ([$member, $idle] as $user) {
            $this->membership($client, $user)->forceFill(['helperOriginType' => 'internal', 'approved' => false, 'blocked_at' => now()])->save();
        }

        $statistic = new \App\Statistic($client);
        [$from, $to] = [now()->subDays(10), now()];
        $numbers = $statistic->numbers($from, $to);
        $this->assertSame([1, 1, 0], [$numbers['helpers'], $numbers['internal'], $numbers['new_members']]);
        $this->assertSame(0, $statistic->total()['active']);
        $this->assertSame([[$member->name, 'intern', 1]], $statistic->helpers($from, $to)->map(fn ($row) => [$row->name, $row->origin, $row->services])->all());
    }

    public function test_name_stays_in_services_but_nothing_new_reaches_the_member()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client, false, ['first_name' => 'Gesa', 'name' => 'Sperrt']);
        $guard = $this->makeQualification($client, 'Wache');
        $this->qualify($member, $guard);
        $past = $this->makeService($client, ['date' => now()->subDays(3)]);
        $future = $this->makeService($client);
        $done = $this->makePosition($past, $guard, ['user_id' => $member->id]);
        $planned = $this->makePosition($future, $guard, ['user_id' => $member->id]);
        foreach ([$past, $future] as $service) {
            PositionCandidature::create(['user_id' => $member->id, 'position_id' => $this->makePosition($service, $guard)->id]);
        }

        $this->actingAs($admin)->post($this->url($client, $member));

        $this->assertSame(1, PositionCandidature::count()); //only the one of the past
        $this->assertSame($member->id, $done->fresh()->user_id);
        $this->get('/servicehistory')->assertOk()->assertSee('Gesa');
        foreach ([[$past, $done], [$future, $planned]] as [$service, $position]) {
            $this->get('/service/' . $service->id . '/edit')->assertOk()
                ->assertSee('<option value="' . $member->id . '" data-subtext="nicht mehr freigegeben" selected>', false);
        }

        $this->assertSame([$admin->email], News::mailAddresses($client, [])->all());
        $this->assertCount(0, News::mailAddresses($client, [$guard->id]));
        Mail::fake();
        $this->make(\App\ServiceInformation::class, ['service_id' => $future->id, 'user_id' => $admin->id, 'client_id' => $client->id, 'content' => 'Text']);
        event(new \App\Events\OnCreateServiceInformation($future));
        Mail::assertNothingQueued();

        foreach ([$planned->id => 0, $this->makePosition($future, $guard, ['user_id' => $admin->id])->id => 1] as $id => $mails) {
            $mailer = \Mockery::mock(\Illuminate\Contracts\Mail\Mailer::class);
            $mailer->shouldReceive('send')->times($mails);
            $position = \App\Position::find($id);
            (new \App\Mail\PositionAssigned($position, $admin, $position->user_id))->send($mailer);
        }

        $member->forceFill(['ical_token' => 'abc'])->save();
        $this->get('/ical/abc')->assertOk()->assertDontSee('BEGIN:VEVENT');
    }
}
