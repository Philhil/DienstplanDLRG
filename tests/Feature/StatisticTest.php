<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class StatisticTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    /** The first and the last day count completely, whatever time it is now. */
    public function test_numbers_for_a_period()
    {
        $this->travelTo('2030-08-15 12:00:00');
        $client = $this->makeClient('A');
        $admin = $this->makeMember($client, true);
        $member = $this->makeMember($client);
        $qualification = $this->makeQualification($client, 'WF');

        $morning = $this->makeService($client, ['date' => '2030-06-01 08:00:00', 'dateEnd' => '2030-06-01 12:00:00']);
        $this->makePosition($morning, $qualification, ['requiredposition' => true, 'user_id' => $member->id]);
        $this->makePosition($morning, $qualification, ['requiredposition' => true]);
        $evening = $this->makeService($client, ['date' => '2030-07-31 18:00:00', 'dateEnd' => '2030-07-31 20:00:00']);
        $this->makePosition($evening, $qualification, ['user_id' => $member->id]);

        //not counted: the days around the period and another client
        $foreign = $this->makeClient('B');
        foreach ([[$client, '2030-05-31 23:00:00'], [$client, '2030-08-01 00:00:00'], [$foreign, '2030-06-15 10:00:00']] as [$owner, $date]) {
            $this->makePosition($this->makeService($owner, ['date' => $date]), $qualification, ['user_id' => $member->id]);
        }

        $stats = $this->actingAs($admin)->post('/statistic', ['from' => '01.06.2030', 'to' => '31.07.2030'])->assertOk()->viewData('timespanStats');
        $this->assertEquals([
            'services' => 2, 'positions_required' => 2, 'positions_assigned_required' => 1, 'positions_optional' => 1, 'positions_assigned_optional' => 1,
            'positions_per_user_avg' => 1, 'users_min1pos' => 1, 'totalservice_hours' => 6, 'users_countpos' => [$member->id => 2],
            'quali_byMonth_pos' => [$qualification->id => ['2030 6' => 2, '2030 7' => 1]],
        ], $stats->only(['services', 'positions_required', 'positions_assigned_required', 'positions_optional', 'positions_assigned_optional',
            'positions_per_user_avg', 'users_min1pos', 'totalservice_hours', 'users_countpos', 'quali_byMonth_pos'])->all());

        $this->actingAs($member)->get('/statistic')->assertStatus(402);
    }
}
