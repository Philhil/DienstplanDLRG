<?php

namespace Tests\Feature;

use App\News;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** What a deleted user did for the client stays. */
class DeleteUserTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    public function test_closed_services_and_news_of_a_deleted_user_stay()
    {
        $client = $this->makeClient('A');
        [$superadmin, $deleted, $member] = [$this->makeMember($client, true, ['role' => 'admin']), $this->makeMember($client, true), $this->makeMember($client)];
        $service = $this->makeService($client, ['date' => now()->subDay(), 'finalized_at' => now(), 'finalized_by' => $deleted->id]);
        $position = $this->makePosition($service, $this->makeQualification($client, 'Wachhelfer'), ['user_id' => $member->id]);
        $news = News::factory()->create(['client_id' => $client->id, 'user_id' => $deleted->id, 'title' => 'Sommerfest']);

        $this->actingAs($superadmin)->delete('/user/' . $deleted->id)->assertRedirect('/superadmin/user');

        $this->assertFalse(User::whereKey($deleted->id)->exists());
        $this->assertNotNull($service->refresh()->finalized_at);
        $this->assertNull($service->finalized_by);
        $this->assertEquals($member->id, $position->refresh()->user_id);
        $this->assertNull($news->refresh()->user_id);
        $this->get('/news')->assertOk()->assertSee('Sommerfest');
        $this->get('/home')->assertOk();
    }
}
