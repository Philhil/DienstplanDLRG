<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Training_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Only admins of the client in the URL (or a superadmin) may remove a user from it. */
class RemoveUserTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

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

    public function test_list_tells_what_happens_and_which_services_are_affected()
    {
        [$client, $other] = [$this->makeClient('A'), $this->makeClient('B')];
        $client->forceFill(['module_training' => true])->save();
        $superadmin = $this->makeMember($client, true, ['role' => 'admin']);
        [$member, $foreign] = [$this->makeMember($client), $this->makeMember($other)];
        foreach ([[$client, 'Bald', now()->addDay()], [$client, 'Vorbei', now()->subDay()], [$other, 'Woanders', now()->addDays(2)]] as [$owner, $name, $date]) {
            $this->makePosition($this->makeService($owner, ['date' => $date]), $this->makeQualification($owner, $name), ['user_id' => $member->id]);
        }
        $training = $this->makeTraining($client, ['title' => 'Kurs']);
        $position = $this->makePosition($training, $this->makeQualification($client, 'Teilnehmer'));
        $this->make(\App\Credit::class, ['position_id' => $position->id, 'qualification_id' => $position->qualification_id, 'points' => 1]);
        $this->make(Training_user::class, ['user_id' => $member->id, 'training_id' => $training->id, 'position_id' => $position->id]);
        $entries = fn ($page) => $page->viewData('upcoming')->map(fn ($list) => $list->map(fn ($entry) => last(explode(' ', $entry['text'])))->all())->all();

        $page = $this->actingAs($superadmin)->get('/user')->assertOk()->assertSee($this->url($client, $member))
            ->assertDontSee('data-url="/user/', false)->assertDontSee($this->url($client, $superadmin));
        $this->assertSame([$member->id => ['Bald', 'Kurs']], $entries($page));
        foreach ($page->viewData('upcoming')[$member->id] as $entry) {
            $this->get($entry['url'])->assertOk();
        }

        $page = $this->get('/superadmin/user')->assertOk()->assertSee('data-url="/user/' . $foreign->id . '"', false)
            ->assertSee($this->url($client, $member))->assertDontSee($this->url($client, $foreign));
        $this->assertSame([$member->id => ['Bald', 'Woanders', 'Kurs']], $entries($page));
        $this->assertNull($page->viewData('upcoming')[$member->id][1]['url']); //another client, the page cannot be opened
    }
}
