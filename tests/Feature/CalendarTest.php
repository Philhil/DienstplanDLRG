<?php

namespace Tests\Feature;

use App\Calendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private function form()
    {
        return ['date' => $this->formDate('2035-06-01 10:00'), 'dateEnd' => $this->formDate('2035-06-01 12:00'), 'title' => 'Sommerfest', 'verantwortlicher' => 'Vorstand', 'location' => 'Halle'];
    }

    public function test_create_change_and_delete()
    {
        $client = $this->makeClient('A');
        $this->actingAs($this->makeMember($client))->post('/calendar', $this->form())->assertStatus(402);
        $this->assertSame(0, Calendar::count());

        $this->actingAs($this->makeMember($client, true))->post('/calendar', $this->form())->assertRedirect('/calendar');
        $row = ['client_id' => $client->id, 'date' => '2035-06-01 10:00:00', 'dateEnd' => '2035-06-01 12:00:00'] + $this->form();
        $this->assertDatabaseHas('calendars', $row);

        $url = '/calendar/' . Calendar::value('id');
        $this->get($url . '/edit')->assertOk()->assertSee('Sommerfest');
        $this->put($url, ['title' => 'Winterfest', 'date' => $this->formDate('2035-12-01 10:00'), 'dateEnd' => ''] + $this->form())->assertRedirect('/calendar');
        $this->assertDatabaseHas('calendars', ['title' => 'Winterfest', 'date' => '2035-12-01 10:00:00', 'dateEnd' => null] + $row);

        $this->delete($url)->assertRedirect('/calendar');
        $this->assertSame(0, Calendar::count());
    }

    public function test_not_in_another_client()
    {
        $foreign = $this->make(Calendar::class, ['client_id' => $this->makeClient('B')->id, 'title' => 'Fremd', 'verantwortlicher' => '', 'date' => now()->addDay()]);
        $url = '/calendar/' . $foreign->id;
        $this->actingAs($this->makeMember($this->makeClient('A'), true))->get($url . '/edit')->assertStatus(402);
        $this->put($url, $this->form())->assertStatus(402);
        $this->delete($url)->assertStatus(402);
        $this->get('/calendar')->assertOk()->assertDontSee('Fremd');
        $this->assertSame('Fremd', $foreign->fresh()->title);
    }

    /** Line breaks, quotes and backslashes in a text must not break the JavaScript of the page. */
    public function test_special_characters_in_the_calendar()
    {
        $client = $this->makeClient('A');
        $text = "Tom's \"Boot\"\r\n</script> \\";
        $service = $this->makeService($client, ['comment' => $text, 'location' => 'Steg']);
        $this->makeTraining($client, ['title' => $text]);
        $this->make(Calendar::class, ['client_id' => $client->id, 'title' => 'Fest', 'verantwortlicher' => $text, 'date' => now()->addDay()]);

        $page = $this->actingAs($this->makeMember($client))->get('/calendar')->assertOk()->getContent();
        preg_match_all('/events: (.*),\R/', $page, $events);
        $events = array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $events[1]);

        $this->assertSame([["Fest ($text)"], [$text], [], ["Wachdienst Steg ($text)"]], array_map(fn ($list) => array_column($list, 'title'), $events));
        $this->assertSame([$service->id, 'service', true], [$events[3][0]['id'], $events[3][0]['groupId'], $events[3][0]['allDay']]);
    }
}
