<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Only admins of the client in the URL (or a superadmin) may remove a user from it. */
class RemoveUserTest extends TestCase
{
    use RefreshDatabase;

    private $demo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->demo = $_SERVER['IS_DEMO'] ?? null;
        $_SERVER['IS_DEMO'] = 'false';
    }

    protected function tearDown(): void
    {
        if ($this->demo === null) {
            unset($_SERVER['IS_DEMO']);
        } else {
            $_SERVER['IS_DEMO'] = $this->demo;
        }
        parent::tearDown();
    }

    private function makeClient($name)
    {
        return Client::create([
            'name' => $name, 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => false, 'mailSenderName' => 'Dienstplan', 'mailReplyAddress' => 'dienstplan@example.com',
        ]);
    }

    private function makeMember(Client $client, $isAdmin = false, array $attributes = [])
    {
        $user = User::factory()->create($attributes + ['currentclient_id' => $client->id]);
        $clientUser = Client_user::create(['client_id' => $client->id, 'user_id' => $user->id, 'isAdmin' => $isAdmin]);
        $clientUser->approved = true;
        $clientUser->save();

        return $user;
    }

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
}
