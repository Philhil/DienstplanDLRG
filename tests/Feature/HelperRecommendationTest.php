<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\HelperRecommendation;
use App\Position;
use App\Qualification;
use App\Service;
use App\Tag;
use App\Training;
use App\Training_user;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Recommended status and missing origin in the helper overview (#167). The season starts on 1 January. */
class HelperRecommendationTest extends TestCase
{
    use RefreshDatabase, UsesClients {
        UsesClients::setUp as private setUpClients;
    }

    private $client;
    private $other;
    private $admin;
    private $qualification;

    protected function setUp(): void
    {
        $this->setUpClients();
        Carbon::setTestNow('2026-10-15 12:00:00');

        $this->client = $this->makeClient('A');
        $this->client->update(['module_training' => true]);
        $this->other = $this->makeClient('B');
        $this->admin = $this->helper(Client_user::STATUS_RED, ['name' => 'Chefin'], ['isAdmin' => true]);
        $this->qualification = new Qualification(['name' => 'RS', 'short' => 'RS', 'isservicedefault' => 0, 'defaultcount' => 0, 'defaultrequiredasposition' => 0]);
        $this->qualification->client_id = $this->client->id;
        $this->qualification->save();
    }

    /** Member since 2020 with an origin, so only the status can be open. */
    private function helper($status, array $attributes = [], array $membership = [])
    {
        $user = $this->makeMember($this->client, false, $attributes);
        $this->membership($user)->forceFill($membership + ['activityStatus' => $status, 'created_at' => '2020-05-01',
            'helperOriginType' => 'internal', 'helperOriginName' => 'OG Nord'])->save();

        return $user;
    }

    private function membership(User $user)
    {
        return Client_user::where(['client_id' => $this->client->id, 'user_id' => $user->id])->first();
    }

    private function serve(User $user, $date, $client = null, $positions = 1)
    {
        $service = new Service(['date' => $date, 'comment' => 'Dienst']);
        $service->client_id = ($client ?? $this->client)->id;
        $service->save();
        for ($i = 0; $i < $positions; $i++) {
            $position = new Position();
            $position->forceFill(['service_id' => $service->id, 'qualification_id' => $this->qualification->id, 'user_id' => $user->id,
                'requiredposition' => true, 'comment' => ''])->save();
        }
    }

    private function train(User $user, $date)
    {
        $training = new Training(['date' => $date, 'title' => 'Fortbildung', 'content' => '']);
        $training->client_id = $this->client->id;
        $training->save();
        $position = new Position();
        $position->forceFill(['training_id' => $training->id, 'qualification_id' => $this->qualification->id])->save();
        Training_user::create(['training_id' => $training->id, 'user_id' => $user->id, 'position_id' => $position->id]);
    }

    private function recommendation(User $user)
    {
        return (new HelperRecommendation($this->client->fresh()))->for(collect([$this->membership($user)]))->get($user->id);
    }

    private function apply(array $users, $status, array $data = [])
    {
        $ids = collect($users)->pluck('id');
        return $this->actingAs($this->admin)->post('/helper/recommendations', $data + ['user_ids' => $ids->all(), 'recommended' => $ids->mapWithKeys(fn ($id) => [$id => $status])->all()]);
    }

    public function test_active_from_three_participations_on()
    {
        $user = $this->helper(Client_user::STATUS_RED);
        $this->serve($user, '2026-02-01');
        $this->serve($user, '2026-03-01');
        $this->assertSame(Client_user::STATUS_YELLOW, $this->recommendation($user)->status);
        $this->assertSame('2 Dienste in dieser Saison', $this->recommendation($user)->reason);

        $this->train($user, '2026-04-01');
        $this->assertSame(Client_user::STATUS_GREEN, $this->recommendation($user)->status);
        $this->assertSame('2 Dienste und 1 Fortbildung in dieser Saison', $this->recommendation($user)->reason);

        $this->assertSame('Dienste, Fortbildungen', (new HelperRecommendation($this->client->fresh()))->sourceNames());

        $this->client->update(['module_training' => false]);
        $this->assertSame(Client_user::STATUS_YELLOW, $this->recommendation($user)->status);
    }

    public function test_every_client_sets_its_own_limit()
    {
        $this->assertSame(3, $this->client->fresh()->activeFrom);
        $user = $this->helper(Client_user::STATUS_RED);
        foreach (['2026-02-01', '2026-03-01', '2026-04-01'] as $date) {
            $this->serve($user, $date);
        }
        $save = fn ($client, $value) => $this->put('/client/' . $client->id, ['name' => $client->name, 'seasonStart' => '01.01', 'mailSenderName' => 'Dienstplan',
            'mailReplyAddress' => 'dienstplan@example.com', 'defaultServiceStart' => '10:00', 'defaultServiceEnd' => '19:00', 'activeFrom' => $value]);

        $this->actingAs($this->admin);
        $save($this->client, 4)->assertOk()->assertSee('name="activeFrom"', false)->assertSee('value="4"', false);
        $this->assertSame(Client_user::STATUS_YELLOW, $this->recommendation($user)->status);
        $this->get('/helper')->assertSee('ab 4 Teilnahmen');
        $save($this->client, 2)->assertOk();
        $this->assertSame(Client_user::STATUS_GREEN, $this->recommendation($user)->status);

        foreach ([1, 0, -3, 101, 2.5, 'x', '', [5]] as $wrong) {
            $save($this->client, $wrong)->assertSessionHasErrors('activeFrom');
        }
        $save($this->other, 5)->assertStatus(402);
        $this->assertSame(2, $this->client->fresh()->activeFrom);
        $this->assertSame(3, $this->other->fresh()->activeFrom);
    }

    public function test_only_real_participations_of_this_client_count()
    {
        $user = $this->helper(Client_user::STATUS_RED);
        $this->serve($user, '2026-02-01', null, 3); //three positions, one service
        $this->serve($user, '2026-12-01'); //planned
        $this->serve($user, '2026-12-02');
        foreach (['2026-03-01', '2026-03-02', '2026-03-03'] as $date) {
            $this->serve($user, $date, $this->other);
        }

        $this->assertSame('1 Dienst in dieser Saison', $this->recommendation($user)->reason);
    }

    public function test_nothing_to_recommend_if_the_status_fits()
    {
        $user = $this->helper(Client_user::STATUS_GREEN);
        foreach (['2026-02-01', '2026-03-01', '2026-04-01'] as $date) {
            $this->serve($user, $date);
        }
        $this->assertNull($this->recommendation($user));
    }

    public function test_not_active_after_more_than_a_season_without_participation()
    {
        $gone = $this->helper(Client_user::STATUS_GREEN);
        $this->serve($gone, '2024-12-31 10:00');
        $lastSeason = $this->helper(Client_user::STATUS_GREEN);
        $this->assertNull($this->recommendation($gone), 'no data of the last season, nobody can be missing');

        $this->serve($lastSeason, '2025-01-01 10:00');
        $this->assertNull($this->recommendation($lastSeason));
        $this->assertSame(Client_user::STATUS_RED, $this->recommendation($gone)->status);
        $this->assertSame('Keine Teilnahme seit 01.01.2025', $this->recommendation($gone)->reason);
    }

    public function test_oldest_members_have_no_date_and_are_not_new()
    {
        $old = $this->helper(Client_user::STATUS_GREEN, [], ['created_at' => null]);
        Client_user::where('user_id', $old->id)->update(['created_at' => null]);
        $this->serve($this->helper(Client_user::STATUS_GREEN), '2025-05-01');
        $this->assertSame(Client_user::STATUS_RED, $this->recommendation($old)->status);
    }

    public function test_season_does_not_have_to_start_in_january()
    {
        $this->client->update(['seasonStart' => '2000-10-01']); //today is 15 October
        $user = $this->helper(Client_user::STATUS_RED);
        foreach (['2025-09-30', '2025-10-01', '2026-09-30', '2026-10-01'] as $date) {
            $this->serve($user, $date);
        }
        $this->assertSame('2 Dienste in der letzten Saison', $this->recommendation($user)->reason);
    }

    public function test_number_of_queries_does_not_grow_with_the_list()
    {
        $without = ['helperOriginType' => null, 'helperOriginName' => null];
        $count = function () {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $this->actingAs($this->admin)->get('/helper')->assertOk();
            return count(\DB::getQueryLog());
        };
        $this->helper(Client_user::STATUS_GREEN, [], $without);
        $count(); //the first request also loads things that are kept afterwards
        $few = $count();
        for ($i = 0; $i < 5; $i++) {
            $this->helper(Client_user::STATUS_GREEN, [], $without);
        }
        $this->assertSame($few, $count());
    }

    public function test_the_last_season_counts_at_the_start_of_a_season()
    {
        $user = $this->helper(Client_user::STATUS_GREEN);
        foreach (['2025-02-01', '2025-03-01', '2025-04-01', '2026-01-10'] as $date) {
            $this->serve($user, $date);
        }
        Carbon::setTestNow('2026-02-01');
        $this->assertNull($this->recommendation($user));
        Client_user::where('user_id', $user->id)->update(['activityStatus' => 'red']);
        $this->assertSame('3 Dienste in der letzten Saison', $this->recommendation($user)->reason);

        Carbon::setTestNow('2026-07-02');
        $this->assertSame('1 Dienst in dieser Saison', $this->recommendation($user)->reason);
    }

    public function test_new_members_and_recent_changes_are_left_alone()
    {
        $new = $this->helper(Client_user::STATUS_GREEN, [], ['created_at' => '2026-01-02']);
        $this->serve($new, '2026-02-01');
        $this->assertNull($this->recommendation($new));

        $user = $this->helper(Client_user::STATUS_GREEN);
        $this->serve($user, '2026-02-01');
        $this->membership($user)->changeStatus(Client_user::STATUS_RED, 'Elternzeit', $this->admin);
        $this->assertNull($this->recommendation($user));
        Carbon::setTestNow(Carbon::now()->addDays(HelperRecommendation::QUIET_DAYS - 20));
        $this->assertNull($this->recommendation($user));
    }

    public function test_quiet_time_ends()
    {
        Carbon::setTestNow('2026-05-01');
        $user = $this->helper(Client_user::STATUS_GREEN);
        $this->serve($user, '2026-02-01');
        $this->membership($user)->changeStatus(Client_user::STATUS_RED, 'Elternzeit', $this->admin);
        Carbon::setTestNow('2026-08-15');
        $this->assertSame(Client_user::STATUS_YELLOW, $this->recommendation($user)->status);
    }

    public function test_overview_shows_open_helpers_and_applies_the_recommendation()
    {
        $user = $this->helper(Client_user::STATUS_GREEN, ['name' => 'Selten']);
        $this->serve($user, '2026-02-01');
        $this->helper(Client_user::STATUS_GREEN, ['name' => 'Passt']);
        $this->helper(Client_user::STATUS_GREEN, ['name' => 'Fremdling'], ['helperOriginType' => null, 'helperOriginName' => null]);
        $this->helper(Client_user::STATUS_RED, ['name' => 'Ruhend'], ['helperOriginType' => null, 'helperOriginName' => null]);

        $this->actingAs($this->admin)->get('/helper')->assertOk()->assertSee('Offene Zuordnungen (2)')
            ->assertSee('Selten')->assertSee('1 Dienst in dieser Saison')->assertSee('Fremdling')->assertSee('Zuordnung offen')
            ->assertDontSee('Passt')->assertDontSee('Ruhend');

        $this->apply([$user], Client_user::STATUS_YELLOW, ['reason' => 'Durchgesehen'])->assertRedirect(route('helper.index') . '#helper-open');
        $this->assertSame(Client_user::STATUS_YELLOW, $this->membership($user)->activityStatus);
        $log = ActivityLog::ofClient($this->client->id)->where('action', ActivityLog::HELPER_STATUS)->sole();
        $this->assertSame('Durchgesehen (1 Dienst in dieser Saison)', $log->reason);
        $this->assertEquals($this->admin->id, $log->actor_id);
        $this->get('/helper')->assertSee('Offene Zuordnungen (1)');
    }

    public function test_only_the_shown_recommendation_is_applied()
    {
        $user = $this->helper(Client_user::STATUS_GREEN);
        $this->serve($user, '2026-02-01');
        $this->apply([$user], Client_user::STATUS_RED)->assertRedirect(); //outdated or manipulated
        $this->apply([$user], null)->assertRedirect();
        $this->assertSame(Client_user::STATUS_GREEN, $this->membership($user)->activityStatus);
        $this->assertSame(0, ActivityLog::count());

        $this->apply([$user], Client_user::STATUS_YELLOW)->assertRedirect();
        $this->assertSame('1 Dienst in dieser Saison', ActivityLog::sole()->reason);
        $this->apply([], Client_user::STATUS_YELLOW)->assertSessionHasErrors('user_ids');
    }

    private function dismiss(User $user, $status)
    {
        return $this->actingAs($this->admin)->post('/helper/recommendations/dismiss', ['user_ids' => [$user->id], 'recommended' => [$user->id => $status]]);
    }

    public function test_declined_recommendation_stays_away_until_another_status_is_recommended()
    {
        $user = $this->helper(Client_user::STATUS_RED, ['name' => 'Selten']);
        $same = $this->helper(Client_user::STATUS_RED, ['name' => 'Ebenso']);
        foreach ([$user, $same] as $helper) {
            $this->serve($helper, '2026-02-01');
        }

        $this->dismiss($user, Client_user::STATUS_GREEN)->assertRedirect(); //outdated or manipulated
        $this->assertSame(0, ActivityLog::count());

        $this->dismiss($user, Client_user::STATUS_YELLOW)->assertRedirect(route('helper.index') . '#helper-open');
        $this->assertNull($this->recommendation($user));
        $this->assertNotNull($this->recommendation($same));
        $this->assertSame(Client_user::STATUS_RED, $this->membership($user)->activityStatus);
        $this->get('/helper')->assertSee('Offene Zuordnungen (1)')->assertSee('Ebenso')->assertDontSee('Selten');
        $log = ActivityLog::sole();
        $this->assertSame(ActivityLog::HELPER_DISMISSED, $log->action);
        $this->assertSame('1 Dienst in dieser Saison', $log->reason);
        $this->assertSame(['Empfohlener Status: gelegentlich aktiv'], $log->changeLines());

        $this->apply([$user], Client_user::STATUS_YELLOW); //from a page that was still open
        $this->dismiss($user, Client_user::STATUS_YELLOW);
        $this->assertSame(Client_user::STATUS_RED, $this->membership($user)->activityStatus);
        $this->assertSame(1, ActivityLog::count());

        $this->serve($user, '2026-03-01');
        $this->assertNull($this->recommendation($user), 'one more service, still the same status');
        $this->serve($user, '2026-04-01');
        $this->assertSame(Client_user::STATUS_GREEN, $this->recommendation($user)->status);
    }

    public function test_declined_recommendation_returns_in_a_new_season_or_after_a_change()
    {
        Carbon::setTestNow('2026-05-01');
        $user = $this->helper(Client_user::STATUS_RED);
        $this->serve($user, '2026-02-01');
        $this->dismiss($user, Client_user::STATUS_YELLOW);
        Carbon::setTestNow('2026-12-31 12:00');
        $this->assertNull($this->recommendation($user));
        Carbon::setTestNow('2027-01-01 12:00');
        $this->assertSame('1 Dienst in der letzten Saison', $this->recommendation($user)->reason);

        Carbon::setTestNow('2026-05-01');
        $this->membership($user)->changeStatus(Client_user::STATUS_GREEN, 'Zurück', $this->admin);
        Carbon::setTestNow('2026-08-15');
        $this->assertSame(Client_user::STATUS_YELLOW, $this->recommendation($user)->status);
    }

    public function test_missing_origin_and_tags_for_several_helpers()
    {
        $without = ['helperOriginType' => null, 'helperOriginName' => null];
        $a = $this->helper(Client_user::STATUS_GREEN, [], $without);
        $b = $this->helper(Client_user::STATUS_GREEN, [], $without);
        $known = $this->helper(Client_user::STATUS_GREEN);
        $ids = [$a->id, $b->id, $known->id];
        $this->actingAs($this->admin);

        $this->post('/helper/origin', ['user_ids' => $ids, 'helperOriginType' => ''])->assertSessionHasErrors(['helperOriginName', 'helperOriginType']);
        $this->post('/helper/origin', ['user_ids' => $ids, 'helperOriginType' => 'external', 'helperOriginName' => 'OG Süd'])->assertRedirect();
        $this->assertSame(['OG Süd', 'OG Süd', 'OG Nord'], array_map(fn ($user) => $this->membership($user)->helperOriginName, [$a, $b, $known]));
        $this->assertSame(2, ActivityLog::where('action', ActivityLog::HELPER_ORIGIN)->count());

        [$old, $new, $foreign] = [$this->tag('Alt'), $this->tag('Neu'), $this->tag('Fremd', $this->other)];
        $this->membership($a)->tags()->attach($old->id);
        $this->post('/helper/tags', ['user_ids' => $ids, 'tags' => []])->assertSessionHasErrors('tags');
        $this->post('/helper/tags', ['user_ids' => $ids, 'tags' => [$foreign->id]])->assertStatus(402);
        $this->post('/helper/tags', ['user_ids' => $ids, 'tags' => [$new->id]])->assertRedirect();
        $this->assertSame(['Alt', 'Neu'], $this->membership($a)->tags()->pluck('name')->all());
        $this->assertSame(['Neu'], $this->membership($b)->tags()->pluck('name')->all());
    }

    private function tag($name, ?Client $client = null)
    {
        $tag = new Tag(['name' => $name, 'color' => 'bg-teal', 'sortorder' => 0, 'internal' => true]);
        $tag->client_id = ($client ?? $this->client)->id;
        $tag->save();

        return $tag;
    }

    public function test_demo_data_shows_every_recommendation()
    {
        $this->admin->delete();
        Client::query()->delete();
        $_SERVER['IS_DEMO'] = 'true';
        foreach (['2026-10-15', '2027-02-04'] as $day) {
            Carbon::setTestNow($day . ' 03:00:00');
            $this->artisan('demo:createDemoClient')->assertExitCode(0);
            $client = Client::sole();
            $recommendations = (new HelperRecommendation($client))->for(Client_user::where('client_id', $client->id)->get());
            $names = User::whereIn('id', $recommendations->keys())->pluck('name', 'id');
            $this->assertEquals(['Yilmaz' => 'red', 'Klein' => 'yellow', 'Fischer' => 'green'],
                array_intersect_key($recommendations->mapWithKeys(fn ($r, $id) => [$names[$id] => $r->status])->all(), array_flip(['Yilmaz', 'Klein', 'Fischer'])), $day);
        }
    }

    public function test_only_admins_and_only_their_client()
    {
        $user = $this->helper(Client_user::STATUS_GREEN, [], ['helperOriginType' => null, 'helperOriginName' => null]);
        $this->serve($user, '2026-02-01');
        $tag = $this->tag('Intern');
        $requests = [
            '/helper/recommendations' => ['recommended' => [$user->id => 'yellow']],
            '/helper/recommendations/dismiss' => ['recommended' => [$user->id => 'yellow']],
            '/helper/origin' => ['helperOriginType' => 'internal', 'helperOriginName' => 'OG Süd'],
            '/helper/tags' => ['tags' => [$tag->id]],
        ];

        foreach ([$user, $this->makeMember($this->other, true)] as $actor) {
            foreach ($requests as $url => $data) {
                $this->actingAs($actor)->post($url, $data + ['user_ids' => [$user->id]])->assertStatus(402);
            }
        }
        $membership = $this->membership($user);
        $this->assertSame(Client_user::STATUS_GREEN, $membership->activityStatus);
        $this->assertNull($membership->helperOriginType);
        $this->assertNull($membership->dismissedStatus);
        $this->assertSame(0, $membership->tags()->count());

        //a superadmin who is not admin of the client sees and sets no tags
        $membership->tags()->attach($tag->id);
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $this->actingAs($superadmin)->get('/helper')->assertOk()->assertSee('Zuordnung offen')->assertDontSee('Intern</span>', false);
        $this->post('/helper/tags', $requests['/helper/tags'] + ['user_ids' => [$user->id]])->assertStatus(402);
    }
}
