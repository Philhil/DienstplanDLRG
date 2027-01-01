<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class ClientFormTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    public function test_start_of_the_season_can_be_changed_to_a_real_day()
    {
        $client = $this->makeClient('A');
        $save = fn ($start) => $this->put('/client/' . $client->id, ['name' => 'A', 'seasonStart' => $start, 'mailSenderName' => 'Dienstplan',
            'mailReplyAddress' => 'a@example.com', 'defaultServiceStart' => '10:00', 'defaultServiceEnd' => '19:00']);
        $this->actingAs($this->makeMember($client, true));

        $save('01.03')->assertOk()->assertSee('value="01.03"', false);

        foreach (['', '31.02', '01.13', '__.__'] as $wrong) {
            $save($wrong)->assertSessionHasErrors('seasonStart');
        }
        $this->assertSame('01.03', $client->fresh()->seasonStart->format('d.m'));
    }
}
