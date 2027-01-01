<?php

namespace Tests\Feature;

use App\Events\PositionAuthorized;
use App\Qualification;
use App\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Creating services with the web form. */
class CreateServiceTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private function makeQualification($client)
    {
        $qualification = new Qualification(['name' => 'Q', 'short' => 'Q', 'isservicedefault' => false]);
        $qualification->client_id = $client->id;
        $qualification->save();

        return $qualification->id;
    }

    public function test_form_creates_service_and_repetitions()
    {
        Event::fake([PositionAuthorized::class]);
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $own = $this->makeQualification($client);
        $foreign = $this->makeQualification($this->makeClient('B'));

        $this->actingAs($admin)->post('/service', [
            'date' => Carbon::tomorrow()->format('Y-m-d\T20:00'), 'dateEnd' => Carbon::tomorrow()->addDay()->format('Y-m-d\T02:00'),
            'comment' => "Fest\n<b>", 'location' => 'See', 'hastoauthorize' => '0',
            'qualification' => [$own, $foreign, $own], 'user' => [$admin->id, 'null', 'null'],
            'position_comment' => ['Turm', 'x', null], 'position_required' => ['1', '0', '0'], 'service_focal' => ['1', '0', '0'],
            'calendar_dates' => [Carbon::tomorrow()->addWeek()->format('Y-m-d')],
        ])->assertRedirect('/service/create')->assertSessionHas('successmessage', '2 neue Dienste erfolgreich angelegt');

        $services = Service::orderBy('date')->get();
        $this->assertCount(2, $services);
        $this->assertSame(Carbon::tomorrow()->addDay()->format('Y-m-d 02:00:00'), (string) $services[0]->dateEnd);
        foreach ($services as $i => $service) {
            $start = Carbon::tomorrow()->addWeeks($i);
            $this->assertSame($start->format('Y-m-d 20:00:00'), (string) $service->date);
            $this->assertSame([$client->id, "Fest\n<b>", 'See', 0], [$service->client_id, $service->comment, $service->location, (int) $service->hastoauthorize]);
            $this->assertEquals([
                ['qualification_id' => $own, 'user_id' => $admin->id, 'comment' => 'Turm', 'requiredposition' => 1, 'service_focal' => 1],
                ['qualification_id' => $own, 'user_id' => null, 'comment' => null, 'requiredposition' => 0, 'service_focal' => 0],
            ], $service->positions()->orderBy('id')->get(['qualification_id', 'user_id', 'comment', 'requiredposition', 'service_focal'])->toArray());
        }
        Event::assertDispatchedTimes(PositionAuthorized::class, 2);
    }

    public function test_end_before_start_is_dropped()
    {
        $client = $this->makeClient('A');
        $this->actingAs($this->makeMember($client, true))->post('/service', [
            'date' => Carbon::tomorrow()->format('Y-m-d\T20:00'), 'dateEnd' => Carbon::tomorrow()->format('Y-m-d\T19:00'), 'hastoauthorize' => '1',
            'qualification' => [$this->makeQualification($client)], 'user' => ['null'], 'position_comment' => [null], 'position_required' => ['0'],
        ])->assertSessionHas('successmessage');

        $this->assertNull(Service::sole()->dateEnd);
    }

    public function test_service_without_positions_is_not_created()
    {
        $this->actingAs($this->makeMember($this->makeClient('A'), true))
            ->post('/service', ['date' => Carbon::tomorrow()->format('Y-m-d\T20:00'), 'hastoauthorize' => '1'])
            ->assertSessionHas('alert-danger');

        $this->assertSame(0, Service::count());
    }
}
