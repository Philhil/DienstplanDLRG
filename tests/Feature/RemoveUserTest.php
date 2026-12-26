<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Only admins of the client in the URL (or a superadmin) may remove a user from it. */
class RemoveUserTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function url(Client $client, User $user)
    {
        return '/client/' . $client->id . '/removeuser/' . $user->id;
    }

    private function isMember(Client $client, User $user)
    {
        return Client_user::where(['client_id' => $client->id, 'user_id' => $user->id])->exists();
    }

    public function test_member_cannot_remove_anybody()
    {
        $client = $this->makeClient('A');
        $member = $this->makeMember($client);
        $victim = $this->makeMember($client);

        $this->actingAs($member)->delete($this->url($client, $victim))->assertStatus(402);
        $this->actingAs($member)->delete($this->url($client, $victim) . '?client_id=' . $client->id)->assertStatus(402);
        $this->assertTrue($this->isMember($client, $victim));
    }

    public function test_admin_cannot_remove_users_of_another_client()
    {
        $own = $this->makeClient('A');
        $other = $this->makeClient('B');
        $admin = $this->makeMember($own, true);
        $victim = $this->makeMember($other, true);

        $this->actingAs($admin)->delete($this->url($other, $victim))->assertStatus(402);
        $this->actingAs($admin)->delete($this->url($other, $victim) . '?client_id=' . $own->id)->assertStatus(402);
        $this->assertTrue($this->isMember($other, $victim));
    }

    public function test_link_does_not_remove_anybody()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $victim = $this->makeMember($client);

        $this->actingAs($admin)->get($this->url($client, $victim))->assertStatus(405);
        $this->assertTrue($this->isMember($client, $victim));
    }

    public function test_admin_and_superadmin_can_remove()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $superadmin = $this->makeMember($this->makeClient('B'), false, ['role' => 'admin']);
        $first = $this->makeMember($client);
        $second = $this->makeMember($client);

        $this->actingAs($admin)->delete($this->url($client, $first))->assertRedirect();
        $this->actingAs($superadmin)->delete($this->url($client, $second))->assertRedirect();
        $this->assertFalse($this->isMember($client, $first));
        $this->assertFalse($this->isMember($client, $second));
        $this->assertNull($first->fresh()->currentclient_id);
    }

    public function test_nobody_removes_himself_with_a_modified_id()
    {
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $this->actingAs($admin)->delete('/client/' . $client->id . '/removeuser/' . $admin->id . 'x');
        $this->assertTrue($this->isMember($client, $admin));
    }
}
