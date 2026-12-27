<?php

namespace Tests\Feature;

use App\PositionCandidature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Two users want the same position of a service, the admin decides. */
class CandidatureTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private $client;
    private $admin;
    private $qualification;
    private $service;
    private $position;
    private $first;
    private $second;

    /** Both users have subscribed to the position. */
    private function prepare()
    {
        Mail::fake();
        $this->client = $this->makeClient('A');
        $this->admin = $this->makeMember($this->client, true);
        $this->qualification = $this->makeQualification($this->client, 'WF');
        $this->service = $this->makeService($this->client);
        $this->position = $this->makePosition($this->service, $this->qualification);
        foreach (['first', 'second'] as $name) {
            $this->$name = $this->makeMember($this->client);
            $this->qualify($this->$name, $this->qualification);
            $this->subscribe($this->$name, $this->position);
        }
        $this->assertCandidates([$this->first, $this->second], $this->position);
    }

    private function subscribe($user, $position)
    {
        return $this->actingAs($user)->post('/position/' . $position->id . '/subscribe')->assertSuccessful()->getContent();
    }

    private function candidature($user, $position)
    {
        return PositionCandidature::where(['user_id' => $user->id, 'position_id' => $position->id])->firstOrFail();
    }

    private function assertCandidates(array $users, $position)
    {
        $this->assertEquals(array_map(fn ($user) => $user->id, $users), $position->candidatures()->orderBy('id')->pluck('user_id')->all());
    }

    public function test_user_removes_only_the_own_candidature()
    {
        $this->prepare();
        $this->actingAs($this->first)->post('/position/' . $this->position->id . '/unsubscribe')->assertOk();
        $this->assertCandidates([$this->second], $this->position);
    }

    public function test_approval_removes_the_other_candidatures()
    {
        $this->prepare();
        $sameService = $this->makePosition($this->service, $this->qualification);
        $otherService = $this->makePosition($this->makeService($this->client), $this->qualification);
        foreach ([$sameService, $otherService] as $position) {
            $this->subscribe($this->first, $position);
        }
        $this->subscribe($this->second, $sameService);

        $this->actingAs($this->admin)->post('/position/' . $this->candidature($this->first, $this->position)->id . '/authorize')->assertSuccessful();

        $this->assertEquals($this->first->id, $this->position->fresh()->user_id);
        $this->assertCandidates([], $this->position);
        $this->assertCandidates([$this->second], $sameService);
        $this->assertCandidates([$this->first], $otherService);
    }

    public function test_admin_declines_a_candidature()
    {
        $this->prepare();
        $url = '/position/' . $this->candidature($this->first, $this->position)->id . '/deauthorize';
        $this->actingAs($this->second)->post($url)->assertStatus(402);
        $this->actingAs($this->admin)->post($url)->assertSuccessful();
        $this->assertCandidates([$this->second], $this->position);
        $this->assertNull($this->position->fresh()->user_id);
    }

    public function test_admin_removes_the_candidature_of_a_user()
    {
        $this->prepare();
        $this->subscribe($this->admin, $this->position);
        $this->post('/position/' . $this->position->id . '/unsubscribe_user/' . $this->first->id)->assertOk();
        $this->assertCandidates([$this->second, $this->admin], $this->position);
    }

    public function test_no_second_position_in_the_same_service()
    {
        $this->prepare();
        $this->position->forceFill(['user_id' => $this->first->id])->save();
        $second = $this->makePosition($this->service, $this->qualification);
        $this->assertSame('false', $this->subscribe($this->first, $second));
        $this->assertCandidates([], $second);
    }

    public function test_list_of_open_candidatures()
    {
        $this->prepare();
        //not listed: without candidates, assigned, in the past, of another client
        $this->makePosition($this->service, $this->qualification);
        $other = $this->makeClient('B');
        $hidden = [
            $this->makePosition($this->makeService($this->client), $this->qualification, ['user_id' => $this->second->id]),
            $this->makePosition($this->makeService($this->client, ['date' => now()->subDays(3)]), $this->qualification),
            $this->makePosition($this->makeService($other), $this->makeQualification($other, 'WF')),
        ];
        foreach ($hidden as $position) {
            $this->make(PositionCandidature::class, ['user_id' => $this->first->id, 'position_id' => $position->id]);
        }

        $response = $this->actingAs($this->admin)->get('/position/list_notAuthorized')->assertOk()->assertSee($this->first->name)->assertSee($this->second->name);
        $this->assertEquals([$this->position->id], $response->viewData('positions')->pluck('id')->all());
        $this->assertSame(2, substr_count($response->getContent(), 'btn-deauthorize">'));
        $this->actingAs($this->first)->get('/position/list_notAuthorized')->assertStatus(402);
    }
}
