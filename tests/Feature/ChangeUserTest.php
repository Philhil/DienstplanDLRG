<?php

namespace Tests\Feature;

use App\Client_user;
use App\Qualification;
use App\Qualification_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Admins change the users of their own client, superadmins everybody, a superadmin is only changed by himself. */
class ChangeUserTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function assertChanges(User $by, User $user, $allowed)
    {
        $mail = 'neu' . uniqid() . '@example.com';
        $response = $this->actingAs($by->fresh())->put('/user/' . $user->id, ['email' => $mail]);
        $allowed ? $response->assertRedirect() : $response->assertStatus(402);
        $this->assertSame($allowed, $user->fresh()->email == $mail);
    }

    public function test_who_may_change_whom()
    {
        $own = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($own, true);
        $member = $this->makeMember($own);
        $stranger = $this->makeMember($other);
        $superadmin = $this->makeMember($own, false, ['role' => 'admin']);
        $secondSuperadmin = $this->makeMember($other, true, ['role' => 'admin']);

        $this->assertChanges($admin, $member, true);
        $this->assertChanges($admin, $admin, true);
        $this->assertChanges($admin, $stranger, false);
        $this->assertChanges($admin, $superadmin, false);
        $this->assertChanges($member, $member, true);
        $this->assertChanges($member, $admin, false);
        $this->assertChanges($superadmin, $stranger, true);
        $this->assertChanges($superadmin, $superadmin, true);
        $this->assertChanges($superadmin, $secondSuperadmin, false);
    }

    public function test_applicant_cannot_be_changed_before_approval()
    {
        $own = $this->makeClient('A');
        $admin = $this->makeMember($own, true);
        $adminOfOther = $this->makeMember($this->makeClient('B'), true);
        Client_user::create(['client_id' => $own->id, 'user_id' => $adminOfOther->id]);

        $this->assertChanges($admin, $adminOfOther, false);
    }

    public function test_profile_only_in_own_client_and_calendar_link_only_for_oneself()
    {
        $own = $this->makeClient('A');
        $admin = $this->makeMember($own, true);
        $member = $this->makeMember($own);
        $stranger = $this->makeMember($this->makeClient('B'));

        $this->actingAs($admin)->get('/user/' . $stranger->id)->assertStatus(402);
        $this->actingAs($admin)->get('/user/' . $member->id)->assertOk()->assertDontSee($member->ical_token);
        $this->actingAs($member)->get('/user/' . $member->id)->assertOk()->assertSee($member->ical_token);
    }

    public function test_only_superadmin_changes_roles()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $superadmin = $this->makeMember($client, false, ['role' => 'admin']);

        $this->actingAs($admin)->put('/user/' . $member->id, ['role' => 'admin'])->assertRedirect();
        $this->actingAs($admin)->put('/user/' . $admin->id, ['role' => 'admin'])->assertRedirect();
        $this->assertFalse($member->fresh()->isSuperAdmin());
        $this->assertFalse($admin->fresh()->isSuperAdmin());
        $this->actingAs($superadmin)->put('/user/' . $member->id, ['role' => 'admin'])->assertRedirect();
        $this->assertTrue($member->fresh()->isSuperAdmin());
    }

    public function test_superadmin_cannot_be_deleted_by_another_one()
    {
        $client = $this->makeClient('A');
        $first = $this->makeMember($client, false, ['role' => 'admin']);
        $second = $this->makeMember($client, false, ['role' => 'admin']);
        $member = $this->makeMember($client);

        $this->actingAs($first)->delete('/user/' . $second->id)->assertStatus(402);
        $this->assertNotNull($second->fresh());
        $this->actingAs($first)->delete('/user/' . $member->id)->assertRedirect();
        $this->assertNull($member->fresh());
    }

    public function test_approval_only_in_own_client()
    {
        Event::fake();
        $own = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($own, true);
        $applicants = [];
        foreach ([$own, $other] as $client) {
            $user = User::factory()->create(['approved' => 0, 'currentclient_id' => $client->id]);
            Client_user::create(['client_id' => $client->id, 'user_id' => $user->id]);
            $applicants[] = $user;
        }

        $this->actingAs($admin)->get('/user/approve/' . $applicants[0]->id)->assertRedirect();
        $this->actingAs($admin)->get('/user/approve/' . $applicants[1]->id)->assertStatus(402);
        $this->assertEquals(1, $applicants[0]->fresh()->approved);
        $this->assertEquals(0, $applicants[1]->fresh()->approved);
    }

    public function test_qualifications_only_in_own_client()
    {
        Event::fake();
        $own = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($own, true);
        $member = $this->makeMember($own);
        $stranger = $this->makeMember($other);
        $quali = [];
        foreach ([$own, $other] as $client) {
            $q = new Qualification(['name' => 'Wachführer', 'short' => 'WF', 'isservicedefault' => false, 'defaultcount' => 0]);
            $q->client_id = $client->id;
            $q->save();
            $quali[] = $q;
        }
        Qualification_user::create(['user_id' => $stranger->id, 'qualification_id' => $quali[1]->id]);

        $assign = fn ($q, $u) => $this->actingAs($admin)->post('/qualification_user/create', ['qualification_id' => $q->id, 'user_id' => $u->id]);
        $assign($quali[0], $member)->assertOk();
        $assign($quali[0], $stranger)->assertStatus(402);
        $assign($quali[1], $member)->assertStatus(402);
        $this->actingAs($admin)->post('/qualification_user/create?user_id=' . $member->id . '&qualification_id=' . $quali[0]->id, ['qualification_id' => $quali[1]->id, 'user_id' => $stranger->id]);
        $this->assertSame(1, Qualification_user::where(['user_id' => $stranger->id])->count());
        $this->actingAs($admin)->post('/qualification_user/delete/' . $stranger->id . '/' . $quali[1]->id)->assertStatus(402);
        $this->assertSame(2, Qualification_user::count());
        $this->actingAs($admin)->post('/qualification_user/delete/' . $member->id . '/' . $quali[0]->id)->assertOk();
        $this->assertSame(1, Qualification_user::count());
    }

    public function test_edit_page_shows_form_only_if_it_can_be_saved()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $superadmin = $this->makeMember($client, false, ['role' => 'admin']);

        $this->actingAs($admin)->get('/user/' . $member->id . '/edit')->assertOk()->assertSee('name="email"', false);
        $this->actingAs($admin)->get('/user/' . $superadmin->id . '/edit')->assertOk()->assertDontSee('name="email"', false)->assertSee('nicht ändern');
        $this->actingAs($member)->get('/user/' . $member->id)->assertOk()->assertSee('name="email"', false);
    }

    /** The first admin of a new client is created unapproved; the superadmin releases the account in the user form. */
    public function test_release_by_superadmin_includes_the_client()
    {
        $client = $this->makeClient('A');
        $other = $this->makeClient('B');
        $superadmin = $this->makeMember($other, false, ['role' => 'admin']);
        $user = $this->makeMember($client, true, ['approved' => false]);
        Client_user::where('user_id', $user->id)->update(['approved' => false]);
        Client_user::create(['client_id' => $other->id, 'user_id' => $user->id, 'isAdmin' => false]);

        $this->actingAs($superadmin)->put('/user/' . $user->id, ['approved' => 1])->assertRedirect();
        $this->assertTrue($user->fresh()->isApprovedMemberOfClient($client->id));
        $this->assertFalse($user->fresh()->isApprovedMemberOfClient($other->id));
        $this->actingAs($user->fresh())->get('/client/' . $client->id . '/edit')->assertOk();
    }

    /** The form has no password field; a password sent anyway would be stored unhashed. */
    public function test_password_cannot_be_sent_with_the_user_form()
    {
        $user = $this->makeMember($this->makeClient('A'));
        $old = $user->fresh()->password;
        $this->actingAs($user)->put('/user/' . $user->id, ['first_name' => 'Neu', 'password' => 'geheim-1234'])->assertRedirect();
        $this->assertSame([$old, 'Neu'], [$user->fresh()->password, $user->fresh()->first_name]);
    }

    public function test_the_admin_gets_back_to_the_list_with_the_user()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        [$admin, $superadmin] = [$this->makeMember($client, true), $this->makeMember($client, true, ['role' => 'admin'])];
        [$member, $foreign] = [$this->makeMember($client), $this->makeMember($other)];

        $this->actingAs($admin)->post('/user/approve/' . $member->id)->assertRedirect('/user');
        $this->put('/user/' . $member->id, ['name' => 'Neu'])->assertRedirect('/user');
        $this->actingAs($superadmin)->put('/user/' . $member->id, ['name' => 'Neuer'])->assertRedirect('/user');
        $this->put('/user/' . $foreign->id, ['name' => 'Fremd'])->assertRedirect('/superadmin/user');
        $this->assertStringContainsString('href="' . url('/user') . '"', view('email.new_user_register', ['user' => $member, 'client' => $client])->render());
    }
}
