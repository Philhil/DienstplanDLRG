<?php

namespace Tests\Feature;

use App\Calendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The native date fields: the forms fill them in the format of the browser and accept that format. */
class DateFieldTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    public function test_new_service_starts_with_the_default_times()
    {
        $client = $this->makeClient('A');
        $client->defaultServiceStart = '20:00';
        $client->defaultServiceEnd = '02:00';
        $client->save();

        $this->actingAs($this->makeMember($client, true))->get('/service/create')->assertOk()
            ->assertSee('type="datetime-local"', false)
            ->assertSee('value="' . today()->format('Y-m-d') . 'T20:00"', false)
            //an end before the start is on the next day
            ->assertSee('value="' . today()->addDay()->format('Y-m-d') . 'T02:00"', false);
    }

    public function test_saved_date_is_shown_again_when_editing()
    {
        $admin = $this->makeMember($this->makeClient('A'), true);
        $this->actingAs($admin)->post('/calendar', ['date' => '2030-07-01T09:15', 'dateEnd' => '2030-07-01T11:45', 'title' => 'Test'])
            ->assertRedirect();

        $calendar = Calendar::firstOrFail();
        $this->assertSame('2030-07-01 09:15:00', $calendar->date->format('Y-m-d H:i:s'));
        $this->get('/calendar/' . $calendar->id . '/edit')->assertOk()
            ->assertSee('value="2030-07-01T09:15"', false)
            ->assertSee('value="2030-07-01T11:45"', false);
    }

    public function test_input_is_kept_after_an_error()
    {
        $admin = $this->makeMember($this->makeClient('A'), true);
        $this->actingAs($admin)->from('/service/create')->followingRedirects()
            ->post('/service', ['date' => '2020-07-01T09:15', 'dateEnd' => '2020-07-01T11:45'])
            ->assertSee('value="2020-07-01T09:15"', false)
            ->assertSee('value="2020-07-01T11:45"', false);
    }
}
