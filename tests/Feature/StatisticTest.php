<?php

namespace Tests\Feature;

use App\Client_user;
use App\Holiday;
use App\Tag;
use App\Training_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class StatisticTest extends TestCase
{
    use RefreshDatabase, MakesServices;
    use UsesClients { setUp as setUpClients; }

    private $client;
    private $admin;
    private $member;
    private $qualification;

    protected function setUp(): void
    {
        $this->setUpClients();
        $this->travelTo('2030-08-15 12:00:00');
        $this->client = $this->makeClient('A');
        $this->client->update(['module_training' => true]);
        $this->admin = $this->makeMember($this->client, true);
        $this->member = $this->makeMember($this->client);
        $this->qualification = $this->makeQualification($this->client, 'WF');
    }

    /** A service of four hours with required positions, null: nobody is assigned. */
    private function service($date, array $users, array $attributes = [])
    {
        $service = $this->makeService($this->client, $attributes + ['date' => $date, 'dateEnd' => \Carbon\Carbon::parse($date)->addHours(4)]);
        foreach ($users as $user) {
            $this->makePosition($service, $this->qualification, ['requiredposition' => true, 'user_id' => $user?->id]);
        }

        return $service;
    }

    private function activeMember()
    {
        $user = $this->makeMember($this->client);
        $this->membership($user)->forceFill(['activityStatus' => Client_user::STATUS_GREEN])->save();
        $this->qualify($user, $this->qualification);

        return $user;
    }

    private function membership(User $user)
    {
        return Client_user::where('user_id', $user->id)->first();
    }

    private function tag($name, $object, $internal = false)
    {
        $tag = $this->make(Tag::class, ['client_id' => $this->client->id, 'name' => $name, 'color' => 'bg-red', 'internal' => $internal]);
        $object->tags()->attach($tag);

        return $tag;
    }

    private function page($query, $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->get('/statistic?' . $query)->assertOk();
    }

    /** The first and the last day count completely, whatever time it is now. */
    public function test_numbers_for_a_period()
    {
        $morning = $this->service('2030-06-01 08:00', [$this->member, null], ['dateEnd' => '2030-06-01 12:30']);
        $this->makePosition($morning, $this->qualification, ['user_id' => $this->member->id]); //second position of the same person
        $this->service('2030-07-31 23:00', [$this->admin], ['dateEnd' => null]);

        //not counted: the days around the period and another client
        $this->service('2030-05-31 23:00', [$this->member]);
        $this->service('2030-08-01 00:00', [$this->member]);
        $this->makePosition($this->makeService($this->makeClient('B'), ['date' => '2030-06-15 10:00']), $this->qualification, ['user_id' => $this->member->id]);

        $numbers = $this->page('from=01.06.2030&to=31.07.2030')->viewData('numbers');
        $this->assertEquals(['services' => 2, 'helpers' => 2, 'internal' => 0, 'external' => 0, 'unassigned' => 2, 'hours' => 4.5, 'without_end' => 1, 'per_helper' => 1, 'required' => 3, 'required_filled' => 2,
            'quota' => 2 / 3, 'optional' => 1, 'optional_filled' => 1, 'optional_quota' => 1, 'new_members' => 0, 'left_members' => null, 'trainings' => 0, 'training_participants' => 0], $numbers);

        $helpers = $this->page('view=helpers&from=01.06.2030&to=31.07.2030')->viewData('helpers')->keyBy('name');
        $this->assertEquals([1, 4.5, 2], [$helpers[$this->member->name]->services, $helpers[$this->member->name]->hours, $helpers[$this->member->name]->positions[$this->qualification->id]]);

        $this->actingAs($this->member)->get('/statistic')->assertStatus(402);
    }

    public function test_running_season_counts_the_past_and_is_compared_with_the_same_days()
    {
        $this->service('2030-03-01 08:00', [$this->member]);
        $this->service('2030-04-01 08:00', [$this->member]);
        $this->service('2030-10-01 08:00', [null]); //planned
        $this->service('2029-03-01 08:00', [$this->member]);
        $this->service('2029-10-01 08:00', [$this->member]); //later than today one year ago
        $training = $this->makeTraining($this->client, ['date' => '2030-05-01 19:00']);
        Training_user::create(['training_id' => $training->id, 'user_id' => $this->member->id, 'position_id' => $this->makePosition($training, $this->qualification)->id]);

        $page = $this->page('')->assertSee('▲ +100 %');
        $this->assertEquals([2, 1.0, 1, 1], array_values(\Illuminate\Support\Arr::only($page->viewData('numbers'), ['services', 'quota', 'trainings', 'training_participants'])));
        $this->assertEquals(1, $page->viewData('previous')['services']);
        $this->assertEquals(['services' => 1, 'open' => 1], $page->viewData('planned'));

        //a whole season has nothing planned
        $this->assertEquals(2, $this->page('season=2029')->viewData('numbers')['services']);
        $this->assertNull($this->page('season=2029')->viewData('planned'));

        //unknown values show the current season
        foreach (['season=1999', 'season[]=1', 'from=x&to=y', 'from=02.01.2030&to=01.01.2030', 'view=x', 'view[]=x', 'tags=x&helper_tags[]=999', 'from=01%00.01.2030&to=01.01.2030', 'from=01.01.0000&to=01.01.2030', 'from[]=1&to[]=1'] as $query) {
            $this->assertEquals(2030, $this->page($query)->assertViewIs('statistic.overview')->viewData('period')['season']);
        }
    }

    public function test_seasons_next_to_each_other()
    {
        $new = $this->makeMember($this->client);
        $this->service('2028-10-01 08:00', [$this->member]);
        $this->service('2029-10-01 08:00', [$this->member]);
        $this->service('2030-03-01 08:00', [$this->member, $new]);
        $this->service('2030-03-02 08:00', [null]);
        $first = $this->tag('Seefest', $this->service('2030-03-03 08:00', [$this->member]));

        $compare = fn ($query) => array_map(fn ($season) => [$season['label'], $season['services'], $season['returning'], $season['first_time']], $this->page($query)->viewData('compared'));
        $this->assertSame([['Saison 2028', 1, null, null], ['Saison 2029', 1, 1, 0], ['Saison 2030', 3, 1, 1]], $compare('view=seasons'));
        $this->assertSame([['Saison 2028', 0, null, null], ['Saison 2029', 0, 0, 0], ['Saison 2030', 3, 1, 1]], $compare('view=seasons&same_day=1'));
        //the first service with this tag, but not the first at all
        $this->assertSame(['Saison 2030', 1, 0, 0], last($compare("view=seasons&tags[]=$first->id")));
    }

    public function test_demand_and_helpers_of_a_qualification()
    {
        [$busy, $unused] = [$this->activeMember(), $this->activeMember()];
        $resting = $this->activeMember();
        $this->membership($resting)->forceFill(['activityStatus' => Client_user::STATUS_YELLOW])->save();
        foreach (range(1, 5) as $day) {
            $this->service("2030-06-0$day 08:00", [$busy]);
        }
        $this->service('2030-06-08 08:00', [null]);
        $this->service('2029-06-08 08:00', [null]); //more than a year ago
        $gap = $this->service('2030-09-01 08:00', [null, null]);
        $this->make(\App\PositionCandidature::class, ['position_id' => $gap->positions->first()->id, 'user_id' => $unused->id]);
        Holiday::create(['user_id' => $unused->id, 'from' => '2030-08-30', 'to' => '2030-09-01']);

        $page = $this->page('view=staff&target=2')->assertSee('ausbilden: 1 zu wenig');
        $row = $page->viewData('staff')->first();
        $this->assertEquals([6, 5 / 6, 2, 3, 1, 3, 1, 2], [$row->required, $row->quota, $row->helpers, $row->needed, $row->missing, $row->load, $row->assigned, $row->open]);
        $this->assertEquals([$unused->id], $row->unused->pluck('id')->all());
        $this->assertEquals([5, 1], [$page->viewData('months')->sum('filled'), $page->viewData('months')->sum('open')]);
        $this->assertEquals([5, 1], [$page->viewData('weekdays')->sum('filled'), $page->viewData('weekdays')->sum('open')]);
        $this->assertEquals([['WF' => 2], 1, 1], [$page->viewData('gaps')->sole()->open->all(), $page->viewData('gaps')->sole()->applied, $page->viewData('gaps')->sole()->absent]);

        foreach (['target[]=5', 'target=0', 'target=x'] as $query) {
            $this->assertSame(10, $this->page('view=staff&' . $query)->viewData('target'));
        }

        //enough helpers, but only 5 of 6 filled
        $this->assertSame('motivate', $this->page('view=staff&target=3')->viewData('staff')->first()->assessment);
        $this->makePosition($this->makeService($this->client, ['date' => '2030-06-20 08:00']), $this->qualification); //optional, no demand
        $this->service('2030-06-09 08:00', [$busy, $busy, $busy, $busy]);
        $this->assertSame('fits', $this->page('view=staff&target=5')->viewData('staff')->first()->assessment);
        $this->assertSame('reserve', $this->page('view=staff&target=10')->viewData('staff')->first()->assessment);
    }

    public function test_filter_by_tags_of_services_and_of_helpers()
    {
        $colleague = $this->activeMember();
        $event = $this->tag('Veranstaltung', $this->service('2030-03-01 08:00', [$this->member, $colleague, null]));
        $this->service('2030-04-01 08:00', [$colleague]);
        $this->service('2030-05-01 08:00', [$this->member]);
        $group = $this->tag('Einsatzgruppe', $this->membership($colleague));

        $numbers = fn ($query) => array_values(\Illuminate\Support\Arr::only($this->page($query)->viewData('numbers'), ['services', 'helpers', 'hours']));
        $this->assertEquals([3, 2, 16], $numbers(''));
        $this->assertEquals([1, 2, 8], $numbers("tags[]=$event->id"));
        $this->assertEquals([2, 1, 8], $numbers("helper_tags[]=$group->id"));
        $this->assertEquals([1, 1, 4], $numbers("tags[]=$event->id&helper_tags[]=$group->id"));

        $page = $this->page('');
        $this->assertEquals([1, 2, 8], [$page->viewData('eventTags')->sole()->services, $page->viewData('eventTags')->sole()->helpers, $page->viewData('eventTags')->sole()->hours]);
        $this->assertEquals([2, 1, 8], [$page->viewData('helperTags')->sole()->services, $page->viewData('helperTags')->sole()->helpers, $page->viewData('helperTags')->sole()->hours]);

        $this->page("view=staff&helper_tags[]=$group->id")->assertDontSee('Plätze je Helfer');
        $this->page("view=staff&tags[]=$event->id&helper_tags[]=$group->id")->assertSee('Plätze je Helfer');

        //the other parts, too; the quota of a group of helpers would be wrong
        $this->assertEquals([$colleague->id], User::whereIn('name', $this->page("view=helpers&helper_tags[]=$group->id")->viewData('helpers')->pluck('name'))->pluck('id')->all());
        $this->assertSame(3, $this->page("view=staff&tags[]=$event->id&helper_tags[]=$group->id")->viewData('staff')->first()->required);
        $this->page("view=seasons&helper_tags[]=$group->id")->assertDontSee('Pflichtplätze besetzt')->assertSee("view=staff&amp;season=2030&amp;helper_tags%5B0%5D=$group->id", false);
    }

    public function test_tags_of_helpers_and_internal_tags_only_for_admins()
    {
        $editor = $this->makeMember($this->client);
        $this->membership($editor)->forceFill(['isStatisticEditor' => true])->save();
        $internal = $this->tag('Intern-Dienst', $this->service('2030-03-01 08:00', [$this->member]), true);
        $group = $this->tag('Einsatzgruppe', $this->membership($this->member));
        $this->service('2030-04-01 08:00', [$editor]);

        $this->page('')->assertSee('Intern-Dienst')->assertSee('Einsatzgruppe');
        foreach (['overview', 'seasons', 'staff', 'helpers'] as $view) {
            $this->page("view=$view&tags[]=$internal->id&helper_tags[]=$group->id", $editor)->assertViewIs('statistic.' . $view)
                ->assertDontSee('Intern-Dienst')->assertDontSee('Einsatzgruppe');
        }
        $this->assertSame(2, $this->page("tags[]=$internal->id&helper_tags[]=$group->id", $editor)->viewData('numbers')['services']);
    }

    public function test_internal_and_external_helpers()
    {
        [$internal, $external, $former] = [$this->member, $this->makeMember($this->client), $this->makeMember($this->client)];
        $this->membership($internal)->forceFill(['helperOriginType' => Client_user::ORIGIN_INTERNAL])->save();
        $this->membership($external)->forceFill(['helperOriginType' => Client_user::ORIGIN_EXTERNAL])->save();
        $this->service('2030-03-01 08:00', [$internal, $external, $former, $this->admin]);
        $this->service('2030-03-02 08:00', [$internal]);
        $this->membership($former)->delete();
        //the origin in another client does not matter
        $this->make(Client_user::class, ['client_id' => $this->makeClient('B')->id, 'user_id' => $this->admin->id, 'approved' => true, 'helperOriginType' => Client_user::ORIGIN_EXTERNAL]);

        $numbers = $this->page('')->assertSee('Externe Einsatzkräfte')->assertSee('Neue Einsatzkräfte')->viewData('numbers');
        $this->assertSame([4, 1, 1, 2], [$numbers['helpers'], $numbers['internal'], $numbers['external'], $numbers['unassigned']]);
        $origins = $this->page('view=helpers')->viewData('helpers')->pluck('origin', 'name');
        $this->assertSame(['intern', 'extern', 'nicht zugeteilt', 'nicht zugeteilt'],
            [$origins[$internal->name], $origins[$external->name], $origins[$former->name], $origins[$this->admin->name]]);
    }

    public function test_members_who_left()
    {
        $this->travelTo('2029-05-01 12:00:00'); //the history starts here
        $superadmin = $this->makeMember($this->makeClient('B'), false, ['role' => 'admin']);
        $applicant = $this->makeMember($this->makeClient('C'));
        $this->actingAs($applicant)->post("/client/{$this->client->id}/apply")->assertRedirect();
        [$blocked, $unblocked, $removed, $deleted, $returned] = array_map(fn () => $this->makeMember($this->client), range(1, 5));
        $this->make(Client_user::class, ['client_id' => $applicant->currentclient_id, 'user_id' => $returned->id, 'approved' => true]); //without any client nobody can apply
        $url = fn ($action, $user) => "/client/{$this->client->id}/{$action}user/{$user->id}";

        $this->travelTo('2030-03-01 12:00:00');
        $this->actingAs($this->admin)->post($url('block', $blocked))->assertRedirect();
        $this->post($url('block', $unblocked))->assertRedirect();
        $this->post($url('unblock', $unblocked))->assertRedirect();
        $this->delete($url('remove', $removed))->assertRedirect();
        $this->delete($url('remove', $returned))->assertRedirect();
        $this->actingAs($returned->fresh())->post("/client/{$this->client->id}/apply")->assertRedirect();
        $this->actingAs($this->admin)->post("/user/approve/$returned->id")->assertRedirect();
        $this->actingAs($superadmin)->delete("/user/$deleted->id")->assertRedirect();
        $this->delete("/user/$applicant->id")->assertRedirect();
        $this->travelTo('2030-06-01 12:00:00');
        $this->actingAs($this->admin)->delete($url('remove', $blocked))->assertRedirect(); //counts once, on the day of the block
        $this->travelTo('2030-08-15 12:00:00');

        $number = fn ($query) => $this->page($query)->viewData('numbers')['left_members'];
        $this->assertSame(3, $number(''));
        $this->assertSame([3, 0], [$number('from=01.03.2030&to=01.03.2030'), $number('from=01.06.2030&to=30.06.2030')]);
        //before the history started, or nothing known because it started within the period
        $this->assertSame([null, null], [$number('from=01.01.2028&to=31.12.2028'), $number('from=01.01.2029&to=31.12.2029')]);
        $this->assertSame(0, $number('from=01.06.2029&to=31.12.2029'));

        $this->service('2029-03-01 08:00', [$this->member]);
        $this->page('view=seasons')->assertSee('Ausgeschiedene Einsatzkräfte');
        $tag = $this->tag('Gruppe', $this->membership($this->member));
        $this->page("helper_tags[]=$tag->id")->assertDontSee('Ausgeschiedene Einsatzkräfte');
    }

    public function test_former_members_stay_in_the_numbers_and_an_empty_client_works()
    {
        foreach (['overview', 'seasons', 'staff', 'helpers'] as $view) {
            $this->page('view=' . $view);
        }

        $this->service('2030-03-01 08:00', [$this->member]);
        $this->membership($this->member)->delete();
        $this->assertSame(1, $this->page('')->viewData('numbers')['helpers']);
        $this->assertTrue($this->page('view=helpers')->viewData('helpers')->contains('name', $this->member->name));
    }
}
