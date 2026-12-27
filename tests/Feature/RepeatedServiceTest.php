<?php

namespace Tests\Feature;

use App\Service;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class RepeatedServiceTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    /** A service on 2 June of next year, repeated on 10 June: the ends of both, as "day hour:minute". */
    private function ends($start, $end)
    {
        $client = $this->makeClient('A');
        $qualification = new \App\Qualification(['name' => 'WF', 'short' => 'WF', 'isservicedefault' => false, 'defaultcount' => 0]);
        $qualification->client_id = $client->id;
        $qualification->save();
        $year = Carbon::now()->year + 1;
        $this->actingAs($this->makeMember($client, true))->post('/service', [
            'date' => '02 06 ' . $year . ' ' . $start, 'dateEnd' => $end ? sprintf($end, '06 ' . $year) : null,
            'hastoauthorize' => 1, 'calendar_dates' => [$year . '-06-10'],
            'qualification' => [$qualification->id], 'user' => ['null'], 'position_comment' => [''], 'position_required' => [1],
        ])->assertRedirect();
        $services = Service::orderBy('date')->get();
        $this->assertSame(['02 ' . $start, '10 ' . $start], $services->map(fn ($s) => $s->date->format('d H:i'))->all());
        return $services->map(fn ($s) => $s->dateEnd ? $s->dateEnd->format('d H:i') : null)->all();
    }

    public function test_same_day()
    {
        $this->assertSame(['02 18:00', '10 18:00'], $this->ends('10:00', '02 %s 18:00'));
    }

    public function test_over_midnight()
    {
        $this->assertSame(['03 02:00', '11 02:00'], $this->ends('20:00', '03 %s 02:00'));
    }

    public function test_several_days()
    {
        $this->assertSame(['04 18:00', '12 18:00'], $this->ends('10:00', '04 %s 18:00'));
    }

    public function test_without_end()
    {
        $this->assertSame([null, null], $this->ends('10:00', null));
    }
}
