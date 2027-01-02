<?php

namespace Tests\Feature;

use App\Actions\CreateService;
use App\Actions\CreateTraining;
use App\Client_user;
use App\Events\NewPositioncandidature;
use App\Events\PositionAuthorized;
use App\Events\PositionLeft;
use App\Events\UserRegistered;
use App\NotificationSetting;
use App\PositionCandidature;
use App\Push;
use App\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\Feature\Concerns\UsesPush;
use Tests\TestCase;

/** Who gets which push notification, and when. */
class PushNotificationTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices, UsesPush;

    private $qualification;

    private function prepare()
    {
        Notification::fake();
        $this->preparePush();
        $this->qualification = $this->makeQualification($this->client, 'Bootsführer');
        $this->qualify($this->member, $this->qualification);
    }

    private function position($userId = null)
    {
        return ['qualification_id' => $this->qualification->id, 'requiredposition' => false, 'user_id' => $userId, 'comment' => 'Geheim', 'service_focal' => 0, 'points' => 1];
    }

    private function createService($days = 3, $userId = null)
    {
        return app(CreateService::class)->create(['date' => now()->addDays($days), 'comment' => 'Geheim'], [$this->position($userId)]);
    }

    public function test_assigned_position_five_minutes_later_if_still_assigned()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $service = $this->makeService($this->client);
        $kept = $this->makePosition($service, $this->qualification, ['user_id' => $this->member->id]);
        $withdrawn = $this->makePosition($service, $this->qualification, ['user_id' => $this->member->id]);
        $own = $this->makePosition($service, $this->qualification, ['user_id' => $this->admin->id]);
        $this->actingAs($this->admin);
        foreach ([$kept, $withdrawn, $own] as $position) {
            event(new PositionAuthorized($position, $this->admin));
        }
        $withdrawn->forceFill(['user_id' => null])->save();
        Auth::logout();

        $this->work();
        $this->assertSame([], $this->pushed());
        $this->travel(6)->minutes();
        $this->work();
        $this->assertSame([$this->member->id => ['Du wurdest eingeteilt | Dienst am ' . $service->date->format('d.m.Y') . ', Musterstadt']], $this->pushed());
    }

    public function test_service_information_for_the_assigned_users()
    {
        $this->prepare();
        $service = $this->makeService($this->client);
        $this->makePosition($service, $this->qualification, ['user_id' => $this->member->id]);
        $this->addDevice($this->makeMember($this->client)); //not assigned

        $this->actingAs($this->admin)->post('/service/' . $service->id . '/inform/store', ['content' => 'Geheim'])->assertRedirect();
        $this->assertSame([$this->member->id => ['Neue Information zu deinem Dienst | Dienst am ' . $service->date->format('d.m.Y') . ', Musterstadt']], $this->pushed());
    }

    public function test_news_only_if_chosen_and_for_the_qualification_also_with_a_mailing_list()
    {
        $this->prepare();
        $this->client->update(['isMailinglistCommunication' => true, 'mailinglistAddress' => 'liste@example.com']);
        $this->actingAs($this->admin)->post('/news', ['title' => 'Eins', 'content' => 'Geheim'])->assertRedirect();
        $this->assertSame([], $this->pushed());

        $other = $this->makeMember($this->client);
        $this->addDevice($other);
        foreach ([$this->admin, $this->member, $other] as $user) {
            $this->choosePush($user, 'news');
        }
        $this->post('/news', ['title' => 'Zwei', 'content' => 'Geheim'])->assertRedirect();
        $this->assertSame([$this->member->id => ['News: Zwei | Musterstadt'], $other->id => ['News: Zwei | Musterstadt']], $this->pushed());
        $this->post('/news', ['title' => 'Drei', 'content' => 'Geheim', 'qualification_ids' => [$this->qualification->id]])->assertRedirect();
        $this->assertSame([$this->member->id => ['News: Drei | Musterstadt']], $this->pushed());
    }

    public function test_admins_hear_of_candidatures_registrations_and_left_positions()
    {
        $this->prepare();
        $position = $this->makePosition($this->makeService($this->client), $this->qualification);
        $candidature = PositionCandidature::create(['position_id' => $position->id, 'user_id' => $this->member->id]);
        $text = ' | Dienst am ' . $position->service->date->format('d.m.Y') . ', Musterstadt';

        event(new NewPositioncandidature($candidature, $this->client));
        event(new UserRegistered($this->member, $this->client));
        event(new PositionLeft($position, $this->member)); //leaving is not allowed in the client
        $this->assertSame([$this->admin->id => ['Neue Meldung für einen Dienst' . $text, 'Neue Registrierung | Musterstadt']], $this->pushed());

        $this->client->update(['leaveServiceAllowed' => true]);
        event(new PositionLeft($position->fresh(), $this->member));
        $this->assertSame([$this->admin->id => ['Jemand hat sich ausgetragen' . $text]], $this->pushed());

        $this->actingAs($this->admin);
        event(new PositionLeft($position->fresh(), $this->admin));
        $this->assertSame([], $this->pushed());
    }

    public function test_training_editors_hear_of_registrations()
    {
        $this->prepare();
        $this->client->forceFill(['module_training' => true])->save();
        Client_user::where('user_id', $this->member->id)->update(['isTrainingEditor' => true]);
        $this->choosePush($this->member, 'training_registered');
        $this->choosePush($this->admin, 'training_registered'); //not an editor
        $position = $this->makePosition($this->makeTraining($this->client), $this->qualification);

        $this->actingAs($this->admin)->post('/position/' . $position->id . '/subscribe_user/' . $this->admin->id)->assertSuccessful();
        $this->assertSame([$this->member->id => ['Neue Anmeldung zu einer Fortbildung | Fortbildung am ' . $position->training->date->format('d.m.Y') . ', Musterstadt']], $this->pushed());

        $this->actingAs($this->member)->post('/position/' . $position->id . '/subscribe')->assertSuccessful();
        $this->assertSame([], $this->pushed());
    }

    public function test_new_services_are_collected_and_only_the_fitting_ones_count()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $other = $this->makeMember($this->client);
        $this->qualify($other, $this->qualification);
        $this->qualify($this->admin, $this->qualification);
        $without = $this->makeMember($this->client); //no qualification
        foreach ([$this->admin, $this->member, $other, $without] as $user) {
            $this->addDevice($user);
            $this->choosePush($user, 'service_created');
        }

        $this->actingAs($this->admin);
        $services = [];
        foreach (range(1, 6) as $days) {
            $services[] = $this->createService($days);
        }
        $services[0]->delete();
        $services[1]->forceFill(['date' => now()->subHour()])->save();
        $services[2]->positions()->update(['user_id' => $without->id]);
        $this->actingAs($other);
        $mine = $this->createService(7);
        $mine->positions()->update(['qualification_id' => $this->makeQualification($this->client, 'Andere')->id]);
        Auth::logout();

        $this->travel(9)->minutes();
        $this->work();
        $this->assertSame([], $this->pushed());
        $this->travel(2)->minutes();
        $this->work();
        $this->assertSame([$this->member->id => ['3 neue Dienste | Musterstadt'], $other->id => ['3 neue Dienste | Musterstadt']], $this->pushed());

        //the next one starts a new collection
        $this->actingAs($other);
        $service = $this->createService();
        Auth::logout();
        $this->travel(11)->minutes();
        $this->work();
        $text = ['Neuer Dienst | Dienst am ' . $service->date->format('d.m.Y') . ', Musterstadt'];
        $this->assertSame([$this->admin->id => $text, $this->member->id => $text], $this->pushed());
    }

    public function test_nothing_is_lost_if_something_is_created_while_the_job_runs()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $this->choosePush($this->member, 'service_created');
        $this->actingAs($this->admin);
        $this->createService();
        $this->travel(11)->minutes();

        $created = false;
        Service::retrieved(function () use (&$created) {
            if (!$created) {
                $created = true;
                $this->createService();
            }
        });
        $this->work();
        $this->assertTrue($created);
        $this->assertCount(1, $this->pushed()[$this->member->id]);
        $this->travel(11)->minutes();
        $this->work();
        $this->assertCount(1, $this->pushed()[$this->member->id]);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_form_with_repetitions_starts_one_collection()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $this->choosePush($this->member, 'service_created');
        $this->actingAs($this->admin)->post('/service', [
            'date' => now()->addDay()->format('Y-m-d\TH:i'), 'hastoauthorize' => '1', 'calendar_dates' => [now()->addDays(8)->format('Y-m-d')],
            'qualification' => [$this->qualification->id], 'user' => ['null'], 'position_comment' => [null], 'position_required' => ['0'],
        ])->assertSessionHas('successmessage');
        $this->assertSame(1, DB::table('jobs')->count());
        $this->travel(11)->minutes();
        $this->work();
        $this->assertSame([$this->member->id => ['2 neue Dienste | Musterstadt']], $this->pushed());
    }

    public function test_services_that_are_rolled_back_are_not_announced()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $this->actingAs($this->admin);
        DB::beginTransaction();
        $this->createService();
        DB::rollBack();
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_training_after_the_creation_or_at_the_chosen_time()
    {
        $this->prepare();
        $this->client->forceFill(['module_training' => true])->save();
        $this->choosePush($this->member, 'training');
        $this->choosePush($this->admin, 'training'); //no qualification
        $this->actingAs($this->admin);
        $create = fn ($sendby) => app(CreateTraining::class)->create(['date' => now()->addDays(3), 'title' => 'Geheim', 'content' => 'Geheim', 'sendbydatetime' => $sendby], [$this->position()]);
        $text = [$this->member->id => ['Neue Fortbildung | Fortbildung am ' . now()->addDays(3)->format('d.m.Y') . ', Musterstadt']];

        $create(null);
        $this->assertSame($text, $this->pushed());
        $create(now()->subMinute());
        $this->assertSame([], $this->pushed());
        $this->artisan('SendTrainingInfo');
        $this->assertSame($text, $this->pushed());
        $this->artisan('SendTrainingInfo');
        $this->assertSame([], $this->pushed());
    }

    public function test_who_may_get_it_is_judged_when_it_is_sent()
    {
        $this->prepare();
        config(['queue.default' => 'database']);
        $blocked = $this->makeMember($this->client, true);
        $former = $this->makeMember($this->client, true);
        $locked = $this->makeMember($this->client, true);
        $changed = $this->makeMember($this->client, true);
        foreach ([$blocked, $former, $locked, $changed] as $user) {
            $this->addDevice($user);
        }
        Push::send(NotificationSetting::USER_REGISTERED, $this->client, 'Titel', 'Text', 1);

        $blocked->client_user()->sole()->block();
        $former->client_user()->delete();
        $locked->forceFill(['approved' => false])->save();
        $this->choosePush($changed, 'user_registered', false);
        $this->work();
        $this->assertSame([$this->admin->id => ['Titel | Text']], $this->pushed());
    }

    public function test_nothing_without_keys_or_in_demo_mode()
    {
        $this->prepare();
        $_SERVER['IS_DEMO'] = 'true';
        event(new UserRegistered($this->member, $this->client));
        $_SERVER['IS_DEMO'] = 'false';
        config(['webpush.vapid.private_key' => null]);
        event(new UserRegistered($this->member, $this->client));
        $this->actingAs($this->admin);
        $this->createService();
        $this->assertSame([], $this->pushed());
    }
}
