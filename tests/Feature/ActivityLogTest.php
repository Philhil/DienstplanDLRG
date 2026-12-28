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
        $this->assertEntry('user.updated', $client, $superadmin, $user, ['approved' => ['old' => false, 'new' => true]]);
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

        //deleting the qualification takes it from everybody who has it
        $second = $this->makeMember($client);
        $qualification->users()->attach([$member->id, $second->id]);
        $this->actingAs($admin)->delete('/qualification/' . $qualification->id)->assertRedirect();
        $this->assertSame(2, ActivityLog::where(['action' => 'qualification.removed', 'client_id' => $client->id, 'actor_id' => $admin->id])->count());
        $this->assertEqualsCanonicalizing([$member->id, $second->id], ActivityLog::pluck('subject_id')->all());
        $this->assertEquals(['qualification' => ['old' => 'Wachführer', 'new' => null]], ActivityLog::first()->changes);
        $this->assertNull(Qualification::find($qualification->id));
    }

    public function test_account_changes_by_others()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client, false, ['mobilenumber' => null]);
        $old = $member->only(['name', 'first_name', 'email']);
        $data = ['name' => 'Neu', 'first_name' => $old['first_name'], 'email' => 'neu@example.com', 'mobilenumber' => '0151 1234567'];

        $this->actingAs($admin)->put('/user/' . $member->id, $data)->assertRedirect();
        $this->assertEntry('user.updated', $client, $admin, $member->fresh(), [
            'name' => ['old' => $old['name'], 'new' => 'Neu'],
            'email' => ['old' => $old['email'], 'new' => 'neu@example.com'],
            'mobilenumber' => ['old' => null, 'new' => '+491511234567'],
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

    public function test_password_cannot_be_set_in_the_user_form()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $superadmin = $this->makeMember($client, false, ['role' => 'admin']);
        $member = $this->makeMember($client);
        $old = $member->only(['password', 'remember_token']);

        foreach ([$admin, $superadmin, $member] as $actor) {
            $this->actingAs($actor)->put('/user/' . $member->id, ['password' => 'geheim-1234', 'remember_token' => 'token-1234'])->assertRedirect();
            $this->assertSame($old, $member->fresh()->only(['password', 'remember_token']));
        }
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_no_secrets()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $secrets = [$member->password, $member->ical_token, $member->remember_token, 'geheim-1234'];

        //also if a caller passes them
        foreach ($secrets as $secret) {
            ActivityLog::record(ActivityLog::USER_UPDATED, $client->id, $member, array_fill_keys(['password', 'remember_token', 'ical_token'], ['old' => $secret, 'new' => 'geheim-1234']));
        }
        $this->assertEquals(['old' => null, 'new' => 'geändert'], ActivityLog::first()->changes['password']); //MySQL sorts the keys of JSON
        $stored = ActivityLog::all()->toJson();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString(trim(json_encode($secret), '"'), $stored);
        }
        $this->actingAs($admin)->get('/activitylog')->assertOk()->assertSee('Passwort: geändert');
    }

    public function test_account_change_by_superadmin_is_logged_in_a_client_of_the_user()
    {
        $own = $this->makeClient('A');
        $first = $this->makeClient('B');
        $second = $this->makeClient('C');
        $superadmin = $this->makeMember($own, false, ['role' => 'admin']);
        $ownAdmin = $this->makeMember($own, true);
        $secondAdmin = $this->makeMember($second, true);
        $user = $this->makeMember($first, false, ['name' => 'Fremd', 'email' => 'alt@example.com', 'mobilenumber' => '0151-alt']);
        $join = function (Client $client) use ($user) {
            Client_user::create(['client_id' => $client->id, 'user_id' => $user->id])->forceFill(['approved' => true])->save();
        };
        $join($second);
        $change = function ($i) use ($superadmin, $user) {
            $this->actingAs($superadmin)->put('/user/' . $user->id, ['email' => 'neu' . $i . '@example.com', 'mobilenumber' => '0151 0000000' . $i])->assertRedirect();
            return ActivityLog::latest('id')->first()->client_id;
        };

        //the current client of the user, then any of his clients, then none
        $user->update(['currentclient_id' => $second->id]);
        $this->assertSame($second->id, $change(1));
        $user->update(['currentclient_id' => null]);
        $this->assertSame($first->id, $change(2));
        $user->update(['currentclient_id' => $own->id]); //left over, he is no member there
        $this->assertSame($first->id, $change(3));
        Client_user::where('user_id', $user->id)->delete();
        $this->assertNull($change(4));
        $this->assertSame(4, ActivityLog::count());

        foreach ([$ownAdmin, $superadmin] as $actor) {
            foreach (['/activitylog', '/activitylog?person=' . $user->id] as $url) {
                $this->actingAs($actor)->get($url)->assertOk()->assertSee('Noch keine Änderungen')
                    ->assertDontSee('Fremd')->assertDontSee('alt@example.com')->assertDontSee('@example.com →')->assertDontSee('0151-')->assertDontSee('+49 151');
            }
        }
        $this->actingAs($secondAdmin)->get('/activitylog')->assertOk()->assertSee('neu1@example.com')->assertDontSee('neu2@example.com');

        //a member of the client in which the superadmin is working
        $join($first);
        $join($own);
        $user->update(['currentclient_id' => $first->id]);
        $this->assertSame($own->id, $change(5));
    }

    public function test_account_change_is_not_shown_to_a_client_the_user_only_applied_to()
    {
        $own = $this->makeClient('A');
        $home = $this->makeClient('B');
        $superadmin = $this->makeMember($own, false, ['role' => 'admin']);
        $ownAdmin = $this->makeMember($own, true);
        $change = function (User $user, $i) use ($superadmin) {
            $this->actingAs($superadmin)->put('/user/' . $user->id, ['mobilenumber' => '0151 0000000' . $i])->assertRedirect();
            return ActivityLog::latest('id')->first()->client_id;
        };

        $user = $this->makeMember($home);
        Client_user::create(['client_id' => $own->id, 'user_id' => $user->id]);
        $this->assertSame($home->id, $change($user, 1));
        $user->update(['currentclient_id' => $own->id]);
        $this->assertSame($home->id, $change($user, 2));

        //no member anywhere: the client he registered for
        $applicant = $this->makeApplicant($home);
        Client_user::create(['client_id' => $own->id, 'user_id' => $applicant->id]);
        $this->assertSame($home->id, $change($applicant, 3));

        $this->actingAs($ownAdmin)->get('/activitylog')->assertOk()->assertSee('Noch keine Änderungen')->assertDontSee('0151-')->assertDontSee('+49 151');
    }

    public function test_every_client_of_a_deleted_user_sees_the_deletion()
    {
        $own = $this->makeClient('A');
        $clients = [$this->makeClient('B'), $this->makeClient('C')];
        $superadmin = $this->makeMember($own, false, ['role' => 'admin']);
        $ownAdmin = $this->makeMember($own, true);
        $data = ['name' => 'Fremd', 'first_name' => 'Fritz', 'email' => 'fremd@example.com', 'mobilenumber' => '0151-1'];
        $user = $this->makeMember($clients[0], false, $data);
        Client_user::create(['client_id' => $clients[1]->id, 'user_id' => $user->id]);

        $this->actingAs($superadmin)->delete('/user/' . $user->id)->assertRedirect();
        $this->assertEqualsCanonicalizing([$clients[0]->id, $clients[1]->id], ActivityLog::where('action', 'user.deleted')->pluck('client_id')->all());
        $this->assertSame(2, ActivityLog::count());
        foreach (ActivityLog::all() as $entry) {
            $this->assertSame(['Fritz Fremd', null], [$entry->subject_label, $entry->changes]);
        }
        foreach ($clients as $client) {
            $this->actingAs($this->makeMember($client, true))->get('/activitylog')->assertOk()->assertSee('Benutzer gelöscht')
                ->assertSee('Fritz Fremd')->assertDontSee('fremd@example.com')->assertDontSee('0151-1');
        }
        $this->actingAs($ownAdmin)->get('/activitylog')->assertOk()->assertSee('Noch keine Änderungen')
            ->assertDontSee('Fremd')->assertDontSee('fremd@example.com')->assertDontSee('0151-1');

        //without any client
        ActivityLog::query()->delete();
        $user = User::factory()->create();
        $this->actingAs($superadmin)->delete('/user/' . $user->id)->assertRedirect();
        $this->assertSame([null], ActivityLog::pluck('client_id')->all());
        $this->actingAs($ownAdmin)->get('/activitylog')->assertSee('Noch keine Änderungen');
    }

    public function test_admins_of_a_new_client()
    {
        Event::fake();
        \Validator::extend('captcha', fn () => true);
        $superadmin = $this->makeMember($this->makeClient('A'), false, ['role' => 'admin']);
        $changes = ['isAdmin' => ['old' => false, 'new' => true]];

        $this->actingAs($superadmin)->post('/client', ['name' => 'Neu', 'seasonStart' => '01.01', 'mailSenderName' => 'Dienstplan',
            'mailReplyAddress' => 'neu@example.com', 'defaultServiceStart' => '10:00', 'defaultServiceEnd' => '18:00'])->assertSessionHasNoErrors();
        $this->assertEntry('member.rights', Client::where('name', 'Neu')->firstOrFail(), $superadmin, $superadmin, $changes);

        \Auth::logout();
        $this->post('/order/basic', ['client_name' => 'Bestellt', 'name' => 'Muster', 'first_name' => 'Mia', 'email' => 'mia@example.com',
            'password' => 'geheim-1234', 'password_confirmation' => 'geheim-1234', 'client_billing' => 'kasse@test.dlrg.de',
            'client_billing_address' => 'Weg 1', 'captcha' => 'x', 'zip' => 'spamprevention', 'street' => ''])->assertOk()->assertViewIs('order.success');
        $client = Client::where('name', 'Bestellt')->firstOrFail();
        $entries = ActivityLog::where(['client_id' => $client->id, 'action' => 'member.rights'])->orderBy('id')->get();
        $this->assertSame([$superadmin->id, User::where('email', 'mia@example.com')->value('id')], $entries->pluck('subject_id')->all());
        $this->assertSame([null, null], $entries->pluck('actor_id')->all()); //nobody is logged in
        $this->assertEquals($changes, $entries->last()->changes);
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
        $this->actingAs($admin)->get('/activitylog')->assertOk()
            ->assertSee('Mia Muster - Gelöschter Benutzer (#' . $member->id . ')')
            ->assertSee('<td>Gelöschter Benutzer (#' . $formerAdmin->id . ')</td>', false);
        $this->actingAs($admin)->get('/user/' . $admin->id . '/edit')->assertOk()->assertSee('Gelöschter Benutzer (#' . $formerAdmin->id . ')');
    }

    public function test_a_deleted_user_is_replaced_by_a_hash_after_one_year()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $superadmin = $this->makeMember($client, true, ['role' => 'admin']);
        $member = $this->makeMember($client, false, ['first_name' => 'Mia', 'name' => 'Muster']);
        $other = $this->makeMember($client, false, ['first_name' => 'Tom', 'name' => 'Test']);
        $contact = ['email' => ['old' => 'mia@example.com', 'new' => 'mia.muster@example.com'], 'mobilenumber' => ['old' => null, 'new' => '+4915112345678']];
        ActivityLog::record(ActivityLog::USER_UPDATED, $client->id, $member, $contact, null, $admin);
        ActivityLog::record(ActivityLog::HELPER_STATUS, $client->id, $member, ['activityStatus' => ['old' => 'aktiv', 'new' => 'nicht aktiv']], 'Mia ist umgezogen', $admin);
        $this->makeEntry($client, $admin, $other, 'Austritt');
        $this->actingAs($superadmin)->delete('/user/' . $member->id)->assertRedirect();
        $about = fn () => ActivityLog::aboutUser($member->id)->orderBy('id')->get();

        //not before the year is over
        $this->travelTo(Carbon::now()->addYear()->subDay());
        $this->artisan('activitylog:anonymize')->assertSuccessful();
        $this->assertSame(['Mia Muster'], $about()->pluck('subject_label')->unique()->all());

        $this->travelTo(Carbon::now()->addDays(2));
        $this->artisan('activitylog:anonymize')->assertSuccessful();
        $entries = $about();
        $this->assertCount(3, $entries);
        $this->assertCount(1, $entries->pluck('subject_label')->unique());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $entries[0]->subject_label);
        $this->assertDoesNotMatchRegularExpression('/mia|muster|1511234/i', $entries->toJson());
        //what was changed stays
        $this->assertEquals(['activityStatus' => ['old' => 'aktiv', 'new' => 'nicht aktiv']], $entries[1]->changes);
        $this->assertSame($admin->id, $entries[1]->actor_id);
        $this->actingAs($admin)->get('/activitylog')->assertOk()->assertDontSee('Muster')
            ->assertSee($entries[0]->subject_label . ' - Gelöschter Benutzer')->assertSee('Handynummer: unkenntlich gemacht')
            ->assertSee('Tom Test')->assertSee('Austritt');

        $this->assertSame(0, ActivityLog::anonymizeDeletedUsers());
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

        foreach (['/activitylog', '/activitylog?person=' . $member->id, '/activitylog?client_id=' . $other->id, '/user/' . $member->id . '/edit'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee('Grund-A')->assertDontSee('Grund-B');
            $this->actingAs($foreignAdmin)->get($url)->assertOk()->assertSee('Grund-B')->assertDontSee('Grund-A');
            $this->actingAs($superadmin)->get($url)->assertOk()->assertSee('Grund-A')->assertDontSee('Grund-B');
            $this->actingAs($member)->get($url)->assertStatus(402);
        }
        $this->actingAs($member)->get('/user/' . $member->id)->assertOk()->assertDontSee('Grund-A');
        $this->actingAs($member)->get('/service')->assertOk()->assertDontSee(route('activitylog.index'));
        $this->actingAs($admin)->get('/service')->assertOk()->assertSee(route('activitylog.index'));
        \Auth::logout();
        $this->get('/activitylog')->assertRedirect('/login');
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

        $total = fn ($query) => $this->actingAs($admin)->get('/activitylog' . $query)->assertOk()->viewData('entries')->total();
        $this->assertSame(33, $total(''));
        $this->assertSame(31, $total('?action=member.removed&person='));
        $this->assertSame(1, $total('?person=' . $admin->id));
        $this->assertSame(0, $total('?action=member.applied&person=' . $member->id));
        $this->actingAs($admin)->get('/activitylog?action=member.removed')->assertSee('action=member.removed&amp;page=2', false);
        $this->actingAs($admin)->get('/activitylog?action=x')->assertSessionHasErrors('action');
        $this->actingAs($admin)->get('/activitylog?person[]=1')->assertSessionHasErrors('person');
    }

    public function test_everything_is_escaped()
    {
        $client = $this->makeClient('A');
        $html = '<b>x</b>';
        $admin = $this->makeMember($client, true, ['name' => $html]);
        $member = $this->makeMember($client, false, ['name' => $html]);
        ActivityLog::record(ActivityLog::USER_UPDATED, $client->id, $member, ['name' => ['old' => $html, 'new' => $html]], $html, $admin);

        foreach (['/activitylog', '/user/' . $member->id . '/edit'] as $url) {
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
}
