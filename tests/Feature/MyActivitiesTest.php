<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Credit;
use App\Position;
use App\PositionCandidature;
use App\Qualification;
use App\Service;
use App\Tag;
use App\Training;
use App\Training_user;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The page "Meine Aktivitäten": only own and fixed services and trainings of the current client. */
class MyActivitiesTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $client;
    private $user;

    private function prepare(array $modules = ['module_training' => true, 'module_training_credit' => true])
    {
        $this->travelTo(Carbon::parse('2026-07-15 12:00'));
        $this->client = $this->makeClient('A');
        $this->client->update($modules);
        $this->user = $this->makeMember($this->client);
    }

    private function qualification(Client $client, $name = 'Wachführer')
    {
        $qualification = new Qualification(['name' => $name, 'short' => 'X', 'isservicedefault' => true, 'defaultcount' => 1, 'defaultrequiredasposition' => true]);
        $qualification->client_id = $client->id;
        $qualification->save();

        return $qualification;
    }

    private function service($comment, $date, $user, ?Client $client = null, $dateEnd = null)
    {
        $client = $client ?? $this->client;
        $service = new Service(['date' => $date, 'dateEnd' => $dateEnd, 'comment' => $comment, 'location' => 'Max-Eyth-See']);
        $service->client_id = $client->id;
        $service->save();

        return $this->position(['service_id' => $service->id], $client, $user);
    }

    private function training($title, $date, $user)
    {
        $training = Training::create(['title' => $title, 'client_id' => $this->client->id, 'content' => '', 'date' => $date]);
        $position = $this->position(['training_id' => $training->id], $this->client, null);
        Credit::create(['position_id' => $position->id, 'qualification_id' => $position->qualification_id, 'points' => 2.5]);
        Training_user::create(['training_id' => $training->id, 'user_id' => $user->id, 'position_id' => $position->id]);
    }

    private function position(array $event, Client $client, $user)
    {
        $position = new Position();
        $position->forceFill($event + ['qualification_id' => $this->qualification($client)->id, 'requiredposition' => true, 'user_id' => $user?->id])->save();

        return $position;
    }

    private function page($query = '')
    {
        return $this->actingAs($this->user->fresh())->get('/myactivities' . $query);
    }

    public function test_shows_own_services_and_trainings_with_totals()
    {
        $this->prepare();
        $this->service('Dienst-alt', '2026-05-01 10:00', $this->user, null, '2026-05-01 18:30');
        $double = $this->service('Dienst-neu', '2026-06-01 10:00', $this->user, null, '2026-06-01 12:00');
        $this->position(['service_id' => $double->service_id], $this->client, $this->user); //second position, same service
        $this->service('Dienst-ohne-Ende', '2026-04-01 10:00', $this->user);
        $this->service('Dienst-kommend', '2026-08-01 10:00', $this->user, null, '2026-08-01 18:00');
        $this->training('Funkkurs', '2026-05-15 19:00', $this->user);

        $response = $this->page()->assertOk()
            ->assertSeeInOrder(['Kommende', 'Dienst-kommend', 'Bisherige', 'Dienst-neu', 'Funkkurs', 'Dienst-alt', 'Dienst-ohne-Ende'])
            ->assertSee('Max-Eyth-See')->assertSee('Wachführer')->assertSee('2,5');

        $totals = $response->viewData('totals');
        $this->assertEquals(['service' => 3, 'training' => 1], $totals['count']->sortKeys()->all());
        $this->assertEquals(10.5, $totals['hours']);
        $this->assertSame(1, $totals['withoutEnd']);
    }

    public function test_nothing_of_others_other_clients_or_mere_applications()
    {
        $this->prepare();
        $colleague = $this->makeMember($this->client);
        $other = $this->makeClient('B');
        $this->service('Dienst-Kollege', '2026-05-01 10:00', $colleague);
        $this->training('Kurs-Kollege', '2026-05-01 10:00', $colleague);
        $this->service('Dienst-B', '2026-05-01 10:00', $this->user, $other);
        $open = $this->service('Dienst-gemeldet', '2026-08-01 10:00', null);
        PositionCandidature::create(['position_id' => $open->id, 'user_id' => $this->user->id]);

        foreach (['', '?season=all', '?season=all&user_id=' . $colleague->id . '&user=' . $colleague->id . '&client_id=' . $other->id] as $query) {
            $this->page($query)->assertOk()->assertSee('Keine Einträge')
                ->assertDontSee('Dienst-Kollege')->assertDontSee('Kurs-Kollege')->assertDontSee('Dienst-B')->assertDontSee('Dienst-gemeldet');
        }
    }

    public function test_filters_by_season_and_type()
    {
        $this->prepare();
        $this->service('Dienst-2024', '2024-06-01 10:00', $this->user);
        $this->service('Dienst-Silvester', '2025-12-31 23:00', $this->user);
        $this->service('Dienst-Neujahr', '2026-01-01 00:00', $this->user);
        $this->training('Funkkurs', '2026-05-15 19:00', $this->user);
        $this->service('Dienst-2027', '2027-02-01 10:00', $this->user);

        $response = $this->page()->assertSee('Dienst-Neujahr')->assertSee('Funkkurs')->assertSee('Dienst-2027')
            ->assertDontSee('Dienst-Silvester')->assertDontSee('Dienst-2024');
        $this->assertSame([2026, 2025, 2024], array_keys($response->viewData('seasons')));

        $this->page('?season=2025')->assertSee('Dienst-Silvester')->assertDontSee('Dienst-Neujahr')->assertDontSee('Dienst-2024');
        $this->page('?season=all')->assertSee('Dienst-Silvester')->assertSee('Dienst-Neujahr')->assertSee('Dienst-2024');
        $trainings = $this->page('?season=all&type=training')->assertSee('Funkkurs')->assertDontSee('Dienst-Neujahr');
        $this->assertCount(0, $trainings->viewData('upcoming')); //the header of every page also names the next services
        $this->page('?season=all&type=service')->assertDontSee('Funkkurs')->assertSee('Dienst-Neujahr');
        $this->page('?season=1900&type=x')->assertOk()->assertSee('Dienst-Neujahr')->assertDontSee('Dienst-Silvester');
        $this->page('?season[]=2025&type[]=service')->assertOk()->assertSee('Dienst-Neujahr');
    }

    private function makeTag($name, ?Client $client = null, $internal = false)
    {
        $tag = new Tag(['name' => $name, 'color' => 'bg-teal', 'sortorder' => 0, 'internal' => $internal]);
        $tag->client_id = ($client ?? $this->client)->id;
        $tag->save();

        return $tag;
    }

    /** The texts of the buttons, active ones with a star. */
    private function chips($response)
    {
        preg_match_all('/aria-pressed="(true|false)"[^>]*>(.*?)<\/a>/s', $response->getContent(), $matches, PREG_SET_ORDER);

        return array_map(fn ($match) => ($match[1] == 'true' ? '*' : '') . trim(strip_tags(preg_replace('/<i .*?<\/i>/', '', $match[2]))), $matches);
    }

    public function test_buttons_filter_by_type_and_tags()
    {
        $this->prepare();
        [$watch, $boat, $unused] = [$this->makeTag('SanDienst'), $this->makeTag('Boot'), $this->makeTag('Unbenutzt')];
        $this->service('Dienst-San', '2026-05-01 10:00', $this->user, null, '2026-05-01 12:00')->service->syncTags([$watch->id]);
        $this->service('Dienst-Boot', '2026-05-02 10:00', $this->user, null, '2026-05-02 15:00')->service->syncTags([$boat->id]);
        $this->service('Dienst-ohne', '2026-05-03 10:00', $this->user);
        $this->service('Dienst-2025', '2025-05-03 10:00', $this->user)->service->syncTags([$watch->id]);
        $this->training('Kurs-San', '2026-05-15 19:00', $this->user);
        Training::first()->syncTags([$watch->id]);

        $response = $this->page()->assertSee('Dienst-ohne');
        $this->assertSame(['Dienste', 'Fortbildungen', 'Boot', 'SanDienst'], $this->chips($response)); //without the unused one

        $san = $this->page("?tags[]=$watch->id")->assertSee('Dienst-San')->assertSee('Kurs-San')
            ->assertDontSee('Dienst-Boot')->assertDontSee('Dienst-ohne')->assertDontSee('Dienst-2025');
        $this->assertSame(['Dienste', 'Fortbildungen', 'Boot', '*SanDienst'], $this->chips($san));
        $this->assertEquals([2, 1], [$san->viewData('totals')['hours'], $san->viewData('totals')['count']['service']]);

        $both = $this->page("?type=service&tags[]=$watch->id&tags[]=$boat->id")->assertSee('Dienst-San')->assertSee('Dienst-Boot')
            ->assertDontSee('Kurs-San')->assertDontSee('Dienst-ohne');
        $this->assertSame(['*Dienste', 'Fortbildungen', '*Boot', '*SanDienst'], $this->chips($both));
        //one more click switches off only this filter
        $both->assertSee(e(route('myactivities', ['season' => 2026, 'type' => 'all', 'tags' => [$boat->id, $watch->id]])), false)
            ->assertSee(e(route('myactivities', ['season' => 2026, 'type' => 'service', 'tags' => [$watch->id]])), false);

        $this->page("?season=2025&tags[]=$boat->id")->assertSee('Keine Einträge');
        $this->page("?tags[]=$unused->id&tags[][]=x")->assertOk()->assertSee('Dienst-ohne');
    }

    public function test_internal_tags_only_for_admins()
    {
        $this->prepare();
        $internal = $this->makeTag('Geheim', null, true);
        $this->service('Dienst-A', '2026-05-01 10:00', $this->user)->service->syncTags([]);
        $service = Service::first();
        $service->tags()->attach($internal->id);
        $this->service('Dienst-B', '2026-05-02 10:00', $this->user);

        $this->page("?tags[]=$internal->id")->assertOk()->assertDontSee('Geheim')->assertSee('Dienst-B');
        Client_user::where('user_id', $this->user->id)->update(['isAdmin' => true]);
        $this->page("?tags[]=$internal->id")->assertOk()->assertSee('Geheim (intern)')->assertSee('Dienst-A')->assertDontSee('Dienst-B');
    }

    public function test_no_trainings_without_the_module()
    {
        $this->prepare(['module_training' => false, 'module_training_credit' => true]);
        $this->service('Dienst-alt', '2026-05-01 10:00', $this->user);
        $this->training('Funkkurs', '2026-05-15 19:00', $this->user);

        $this->page('?type=training')->assertOk()->assertSee('Dienst-alt')
            ->assertDontSee('Funkkurs')->assertDontSee('Fortbildung')->assertDontSee('Punkte');
    }

    public function test_pages_keep_the_filter_and_need_no_query_per_row()
    {
        $this->prepare();
        $this->service('Dienst-erster', '2025-02-01 10:00', $this->user);
        $this->training('Funkkurs', '2025-02-02 10:00', $this->user);
        DB::enableQueryLog();
        $this->page('?season=2025&type=all')->assertOk();
        $queries = count(DB::getQueryLog());

        for ($i = 0; $i < 30; $i++) {
            $this->service('Dienst', '2025-03-01 10:00', $this->user);
        }
        $this->training('Funkkurs', '2025-02-03 10:00', $this->user);
        DB::flushQueryLog();
        $this->page('?season=2025&type=all')->assertOk()->assertDontSee('Dienst-erster')->assertSee('season=2025&amp;type=all&amp;page=2', false);
        $this->assertCount($queries, DB::getQueryLog());
        $this->page('?season=2025&page=2')->assertSee('Dienst-erster');

        $tag = $this->makeTag('SanDienst');
        Service::all()->each->syncTags([$tag->id]);
        $next = $this->page("?season=2025&tags[]=$tag->id")->viewData('past')->nextPageUrl();
        $this->get($next)->assertOk()->assertSee('Dienst-erster')->assertDontSee('Funkkurs');
    }

    public function test_texts_are_escaped()
    {
        $this->prepare();
        $this->service('<script>alert(1)</script>', '2026-05-01 10:00', $this->user);

        $this->page()->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('<script>alert(1)</script>');
    }

    public function test_link_in_menu_and_on_the_own_profile_only()
    {
        $this->prepare();
        $this->get('/myactivities')->assertRedirect('/login');
        $this->client->update(['module_training' => true]);
        $this->page()->assertSee('Meine Aktivitäten')->assertSee('Deine Dienste und Fortbildungen');
        $this->client->update(['module_training' => false]);
        $this->page()->assertSee('Deine Dienste')->assertDontSee('Deine Dienste und Fortbildungen');
        $this->actingAs($this->user)->get('/user/' . $this->user->id)->assertSee('Meine Aktivitäten ansehen');

        $admin = $this->makeMember($this->client, true);
        $this->actingAs($admin)->get('/user/' . $this->user->id)->assertOk()->assertDontSee('Meine Aktivitäten ansehen');
    }

    public function test_admin_sees_the_activities_of_a_member()
    {
        $this->prepare();
        $admin = $this->makeMember($this->client, true);
        $this->service('Dienst-alt', '2026-05-01 10:00', $this->user, null, '2026-05-01 18:00');
        $this->service('Dienst-kommend', '2026-08-01 10:00', $this->user);
        $this->service('Dienst-Admin', '2026-05-02 10:00', $admin);
        $this->service('Dienst-B', '2026-05-03 10:00', $this->user, $this->makeClient('B'));
        $this->client->update(['leaveServiceAllowed' => true]);
        $url = route('user.activities', $this->user->id);

        $response = $this->actingAs($admin->fresh())->get($url)->assertOk()
            ->assertSee('Aktivitäten von ' . $this->user->first_name)->assertDontSee('Deine Dienste')
            ->assertSee('Dienst-alt')->assertSee('Dienst-kommend')->assertDontSee('Dienst-Admin')->assertDontSee('Dienst-B')
            ->assertSee($url . '?season=2026&amp;type=service', false) //the filters stay with this user
            ->assertDontSee('positionid=', false); //only the user can leave a service here
        $this->assertEquals(8, $response->viewData('totals')['hours']);

        $this->get('/user')->assertSee($url);
        $this->get("/user/{$this->user->id}/edit")->assertSee($url);
    }

    public function test_activities_of_others_only_for_admins_and_only_of_members()
    {
        $this->prepare();
        $url = route('user.activities', $this->user->id);

        $this->actingAs($this->makeMember($this->client)->fresh())->get($url)->assertStatus(402);
        $this->actingAs($this->makeMember($this->makeClient('B'), true)->fresh())->get($url)->assertStatus(402);

        //an application is not a membership
        Client_user::where('user_id', $this->user->id)->update(['approved' => false]);
        $this->actingAs($this->makeMember($this->client, true)->fresh())->get($url)->assertStatus(402);
    }
}
