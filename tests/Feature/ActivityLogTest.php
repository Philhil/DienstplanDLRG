<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Qualification;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The history: who changed what, visible only for admins of the client. */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    /** Exactly one new entry with these values. */
    private function assertEntry($action, Client $client, User $actor, $subject, $changes = null)
    {
        $this->assertSame(1, ActivityLog::count());
        $entry = ActivityLog::first();
        $isUser = $subject instanceof User;
        $this->assertSame(
            [$action, $client->id, $actor->id, $isUser ? 'user' : 'client', $subject->id, $isUser ? $subject->first_name . ' ' . $subject->name : $subject->name],
            [$entry->action, $entry->client_id, $entry->actor_id, $entry->subject_type, $entry->subject_id, $entry->subject_label]
        );
        $this->assertEquals($changes, $entry->changes);
        $this->assertNotNull($entry->created_at);
        ActivityLog::query()->delete();
    }

    private function makeApplicant(Client $client, $approved = false)
    {
        $user = User::factory()->create(['approved' => $approved, 'currentclient_id' => $client->id]);
        Client_user::create(['client_id' => $client->id, 'user_id' => $user->id]);
        return $user;
    }

    private function makeQualification(Client $client)
    {
        $qualification = new Qualification(['name' => 'Wachführer', 'short' => 'WF', 'isservicedefault' => false, 'defaultcount' => 0]);
        $qualification->client_id = $client->id;
        $qualification->save();
        return $qualification;
    }

    private function makeEntry(Client $client, User $actor, User $subject, $reason = null)
    {
        return ActivityLog::record(ActivityLog::MEMBER_REMOVED, $client->id, $subject, [], $reason, $actor);
    }

    public function test_rights()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);

        foreach (['admin' => 'isAdmin', 'trainingeditor' => 'isTrainingEditor', 'statisticeditor' => 'isStatisticEditor'] as $url => $right) {
            foreach ([1, 0] as $value) {
                $data = ['client_id' => $client->id, 'user_id' => $member->id, $right => $value];
                $this->actingAs($admin)->post('/client_user/' . $url, $data)->assertOk()->assertSee('true');
                $this->assertEquals($value, Client_user::where('user_id', $member->id)->first()->$right);
                $this->assertEntry('member.rights', $client, $admin, $member, [$right => ['old' => !$value, 'new' => (bool) $value]]);

                $this->actingAs($admin)->post('/client_user/' . $url, $data)->assertOk(); //no change
                $this->assertSame(0, ActivityLog::count());
            }
        }

        //the last admin stays
        $this->actingAs($admin)->post('/client_user/admin', ['client_id' => $client->id, 'user_id' => $admin->id, 'isAdmin' => 0])->assertSee('false');
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_approval()
    {
        Event::fake();
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $new = $this->makeApplicant($client);
        $known = $this->makeApplicant($client, true);
        $approved = ['old' => false, 'new' => true];

        $this->actingAs($admin)->post('/user/approve/' . $new->id)->assertRedirect();
        $this->assertEntry('member.approved', $client, $admin, $new, ['member_approved' => $approved, 'approved' => $approved]);
        $this->actingAs($admin)->post('/user/approve/' . $known->id)->assertRedirect();
        $this->assertEntry('member.approved', $client, $admin, $known, ['member_approved' => $approved]);
        $this->actingAs($admin)->post('/user/approve/' . $known->id)->assertRedirect();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_release_by_superadmin()
    {
        $client = $this->makeClient('A');
        $other = $this->makeClient('B');
        $superadmin = $this->makeMember($other, false, ['role' => 'admin']);
        $user = $this->makeApplicant($client);

        $this->actingAs($superadmin)->put('/user/' . $user->id, ['approved' => 1])->assertRedirect();
        $entry = ActivityLog::where('action', 'member.approved')->first();
        $this->assertSame([$client->id, $superadmin->id, $user->id], [$entry->client_id, $entry->actor_id, $entry->subject_id]);
        $entry->delete();
        $this->assertEntry('user.updated', $other, $superadmin, $user, ['approved' => ['old' => false, 'new' => true]]);
    }

    public function test_application_withdrawal_and_removal()
    {
        Event::fake();
        $client = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($other, true);
        $user = $this->makeMember($client);

        $this->actingAs($user)->post('/client/' . $other->id . '/apply')->assertRedirect();
        $this->assertEntry('member.applied', $other, $user, $user);
        $this->actingAs($user)->post('/client/' . $other->id . '/apply')->assertRedirect();
        $this->assertSame(0, ActivityLog::count());

        $this->actingAs($user)->post('/client/' . $other->id . '/apply/revert')->assertRedirect();
        $this->assertEntry('member.withdrawn', $other, $user, $user);
        $this->actingAs($user)->post('/client/' . $other->id . '/apply/revert')->assertRedirect();
        $this->assertSame(0, ActivityLog::count());

        $member = $this->makeMember($other);
        $this->actingAs($admin)->delete('/client/' . $other->id . '/removeuser/' . $member->id)->assertRedirect();
        $this->assertEntry('member.removed', $other, $admin, $member);
        $this->actingAs($admin)->delete('/client/' . $other->id . '/removeuser/' . $member->id)->assertRedirect();
        $this->actingAs($admin)->delete('/client/' . $other->id . '/removeuser/' . $admin->id)->assertRedirect();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_registration_is_an_application()
    {
        Event::fake();
        $client = $this->makeClient('A');
        \Validator::extend('captcha', fn () => true);

        $this->post('/register', ['name' => 'Muster', 'first_name' => 'Mia', 'email' => 'mia@example.com', 'password' => 'geheim-1234',
            'password_confirmation' => 'geheim-1234', 'captcha' => 'x', 'zip' => 'spamprevention', 'street' => '', 'client' => [$client->id]])
            ->assertRedirect(route('auth.success'));
        $user = User::where('email', 'mia@example.com')->firstOrFail();
        $this->assertEntry('member.applied', $client, $user, $user);
    }

    public function test_qualifications()
    {
        Event::fake();
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $superadmin = $this->makeMember($this->makeClient('B'), true, ['role' => 'admin']);
        $member = $this->makeMember($client);
        $qualification = $this->makeQualification($client);
        $data = ['qualification_id' => $qualification->id, 'user_id' => $member->id];
        $delete = '/qualification_user/delete/' . $member->id . '/' . $qualification->id;

        $this->actingAs($admin)->post('/qualification_user/create', $data)->assertOk();
        $this->assertEntry('qualification.assigned', $client, $admin, $member, ['qualification' => ['old' => null, 'new' => 'Wachführer']]);
        $this->actingAs($admin)->post('/qualification_user/create', $data)->assertOk(); //already assigned
        $this->assertSame(0, ActivityLog::count());

        //belongs to the client of the qualification, not to that of the superadmin
        $this->actingAs($superadmin)->post($delete)->assertOk();
        $this->assertEntry('qualification.removed', $client, $superadmin, $member, ['qualification' => ['old' => 'Wachführer', 'new' => null]]);
        $this->actingAs($superadmin)->post($delete)->assertOk();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_account_changes_by_others()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client, false, ['mobilenumber' => null]);
        $old = $member->only(['name', 'first_name', 'email']);
        $data = ['name' => 'Neu', 'first_name' => $old['first_name'], 'email' => 'neu@example.com', 'mobilenumber' => '+49 151 1'];

        $this->actingAs($admin)->put('/user/' . $member->id, $data)->assertRedirect();
        $this->assertEntry('user.updated', $client, $admin, $member->fresh(), [
            'name' => ['old' => $old['name'], 'new' => 'Neu'],
            'email' => ['old' => $old['email'], 'new' => 'neu@example.com'],
            'mobilenumber' => ['old' => null, 'new' => '+49 151 1'],
        ]);

        $this->actingAs($admin)->put('/user/' . $member->id, $data)->assertRedirect(); //no change
        $this->actingAs($member->fresh())->put('/user/' . $member->id, ['name' => 'Selbst'])->assertRedirect(); //by himself
        $this->assertSame('Selbst', $member->fresh()->name);
        $this->assertSame(0, ActivityLog::count());

        //an admin cannot change the role, so there is nothing to log
        $this->actingAs($admin)->put('/user/' . $member->id, ['role' => 'admin'])->assertRedirect();
        $this->assertSame(0, ActivityLog::count());
        $superadmin = $this->makeMember($client, false, ['role' => 'admin']);
        $this->actingAs($superadmin)->put('/user/' . $member->id, ['role' => 'admin'])->assertRedirect();
        $this->assertEntry('user.updated', $client, $superadmin, $member->fresh(), ['role' => ['old' => 'benutzer', 'new' => 'admin']]);
    }

    public function test_no_secrets()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $secrets = [$member->password, $member->ical_token, $member->remember_token, 'geheim-1234', 'token-1234'];

        $this->actingAs($admin)->put('/user/' . $member->id, ['password' => 'geheim-1234', 'ical_token' => 'token-1234', 'remember_token' => 'token-1234'])->assertRedirect();
        $this->assertSame(['password' => ['old' => null, 'new' => 'geändert']], ActivityLog::first()->changes);

        //also if a caller passes them
        ActivityLog::record(ActivityLog::USER_UPDATED, $client->id, $member, array_fill_keys(ActivityLog::SECRET_FIELDS, ['old' => $secrets[1], 'new' => 'token-1234']));
        $stored = ActivityLog::all()->toJson();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $stored);
        }
        $this->actingAs($admin)->get('/activity')->assertOk()->assertSee('Passwort: geändert');
    }

    public function test_entries_survive_the_deletion_of_user_and_client()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $superadmin = $this->makeMember($client, true, ['role' => 'admin']);
        $formerAdmin = $this->makeMember($client, true);
        $member = $this->makeMember($client, false, ['name' => 'Muster', 'first_name' => 'Mia']);
        $this->makeEntry($client, $formerAdmin, $admin);
        $other = $this->makeClient('B');
        $kept = $this->makeEntry($other, $admin, $admin);

        $this->actingAs($superadmin)->delete('/user/' . $formerAdmin->id)->assertRedirect();
        $this->actingAs($superadmin)->delete('/user/' . $member->id)->assertRedirect();
        $other->delete();

        $this->assertSame(4, ActivityLog::count());
        $this->assertSame($other->id, $kept->fresh()->client_id);
        $entry = ActivityLog::aboutUser($member->id)->first();
        $this->assertSame(['user.deleted', 'Mia Muster', $client->id], [$entry->action, $entry->subject_label, $entry->client_id]);
        $this->assertSame($formerAdmin->id, ActivityLog::first()->actor_id);
        $this->actingAs($admin)->get('/activity')->assertOk()
            ->assertSee('Mia Muster - Gelöschter Benutzer (#' . $member->id . ')')
            ->assertSee('<td>Gelöschter Benutzer (#' . $formerAdmin->id . ')</td>', false);
        $this->actingAs($admin)->get('/user/' . $admin->id . '/edit')->assertOk()->assertSee('Gelöschter Benutzer (#' . $formerAdmin->id . ')');
    }

    public function test_module_switches()
    {
        $client = $this->makeClient('A');
        $superadmin = $this->makeMember($this->makeClient('B'), false, ['role' => 'admin']);
        $client->module_survey = 0;
        $client->save();
        $data = ['client_id' => $client->id, 'module' => 'module_survey', 'state' => 'true'];

        $this->actingAs($superadmin)->post('/client/module', $data)->assertOk();
        $this->assertEntry('client.modules', $client, $superadmin, $client, ['module_survey' => ['old' => false, 'new' => true]]);
        $this->actingAs($superadmin)->post('/client/module', $data)->assertOk();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_only_admins_of_the_client_see_its_entries()
    {
        $own = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($own, true);
        $foreignAdmin = $this->makeMember($other, true);
        $superadmin = $this->makeMember($own, false, ['role' => 'admin']);
        $member = $this->makeMember($own);
        Client_user::create(['client_id' => $other->id, 'user_id' => $member->id])->forceFill(['approved' => true])->save();
        $this->makeEntry($own, $admin, $member, 'Grund-A');
        $this->makeEntry($other, $foreignAdmin, $member, 'Grund-B');

        foreach (['/activity', '/activity?person=' . $member->id, '/activity?client_id=' . $other->id, '/user/' . $member->id . '/edit'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('Grund-A')->assertDontSee('Grund-B');
            $this->actingAs($foreignAdmin)->get($url)->assertOk()->assertSee('Grund-B')->assertDontSee('Grund-A');
            $this->actingAs($superadmin)->get($url)->assertOk()->assertSee('Grund-A')->assertDontSee('Grund-B');
            $this->actingAs($member)->get($url)->assertStatus(402);
        }
        $this->actingAs($member)->get('/user/' . $member->id)->assertOk()->assertDontSee('Grund-A');
        $this->actingAs($member)->get('/service')->assertOk()->assertDontSee(route('activity.index'));
        $this->actingAs($admin)->get('/service')->assertOk()->assertSee(route('activity.index'));
        \Auth::logout();
        $this->get('/activity')->assertRedirect('/login');
    }

    public function test_filter_and_pages()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        for ($i = 0; $i < 31; $i++) {
            $this->makeEntry($client, $admin, $member);
        }
        ActivityLog::record(ActivityLog::MEMBER_APPLIED, $client->id, $admin, [], null, $admin);
        //a client may have the same id as a person
        ActivityLog::record(ActivityLog::CLIENT_MODULES, $client->id, $client, [], null, $admin);

        $total = fn ($query) => $this->actingAs($admin)->get('/activity' . $query)->assertOk()->viewData('entries')->total();
        $this->assertSame(33, $total(''));
        $this->assertSame(31, $total('?action=member.removed&person='));
        $this->assertSame(1, $total('?person=' . $admin->id));
        $this->assertSame(0, $total('?action=member.applied&person=' . $member->id));
        $this->actingAs($admin)->get('/activity?action=member.removed')->assertSee('action=member.removed&amp;page=2', false);
        $this->actingAs($admin)->get('/activity?action=x')->assertSessionHasErrors('action');
        $this->actingAs($admin)->get('/activity?person[]=1')->assertSessionHasErrors('person');
    }

    public function test_everything_is_escaped()
    {
        $client = $this->makeClient('A');
        $html = '<b>x</b>';
        $admin = $this->makeMember($client, true, ['name' => $html]);
        $member = $this->makeMember($client, false, ['name' => $html]);
        ActivityLog::record(ActivityLog::USER_UPDATED, $client->id, $member, ['name' => ['old' => $html, 'new' => $html]], $html, $admin);

        foreach (['/activity', '/user/' . $member->id . '/edit'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('Nachname: ' . $html . ' → ' . $html)->assertDontSee($html, false);
        }
    }

    public function test_entries_cannot_be_changed()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $entry = $this->makeEntry($client, $admin, $admin);

        $this->expectException(\LogicException::class);
        $entry->update(['reason' => 'x']);
    }

    public function test_prune()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        foreach ([25, 23] as $months) {
            $this->travelTo(Carbon::now()->subMonthsNoOverflow($months), fn () => $this->makeEntry($client, $admin, $admin, 'vor ' . $months));
        }

        $this->artisan('activity:prune')->assertExitCode(0);
        $this->assertSame(['vor 23'], ActivityLog::pluck('reason')->all());

        config(['activity.retention_months' => 0]); //a wrong value deletes nothing
        $this->artisan('activity:prune')->assertExitCode(1);
        $this->assertSame(1, ActivityLog::count());
        config(['activity.retention_months' => 12]);
        $this->artisan('activity:prune')->assertExitCode(0);
        $this->assertSame(0, ActivityLog::count());

        $this->artisan('schedule:list')->expectsOutputToContain('activity:prune');
    }
}
