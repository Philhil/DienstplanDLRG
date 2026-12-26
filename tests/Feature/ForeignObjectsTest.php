<?php

namespace Tests\Feature;

use App\Client_user;
use App\News;
use App\Position;
use App\PositionCandidature;
use App\Qualification;
use App\Service;
use App\Survey;
use App\Training;
use App\Training_user;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** An admin or editor of one client must not reach the objects of another client by their id. */
class ForeignObjectsTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $admin;
    private $own;
    private $foreign;

    private function prepare()
    {
        Event::fake();
        $this->own = $this->objects('A');
        $this->foreign = $this->objects('B');
        $this->admin = $this->makeMember($this->own->client, true);
    }

    /** A client with one object of every kind. */
    private function objects($name)
    {
        $o = new \stdClass();
        $o->client = $this->makeClient($name);
        $o->client->forceFill(['module_training' => true, 'module_survey' => true])->save();
        $o->member = $this->makeMember($o->client);
        $o->qualification = $this->make(Qualification::class, ['client_id' => $o->client->id, 'name' => 'Quali' . $name, 'short' => $name]);
        $o->service = $this->make(Service::class, ['client_id' => $o->client->id, 'date' => now()->addDay(), 'comment' => 'Dienst' . $name, 'location' => 'Ort', 'hastoauthorize' => true]);
        $o->training = $this->make(Training::class, ['client_id' => $o->client->id, 'date' => now()->addDay(), 'title' => 'Fortbildung' . $name, 'content' => 'x', 'location' => 'Ort']);
        $o->news = $this->make(News::class, ['client_id' => $o->client->id, 'user_id' => $o->member->id, 'title' => 'News' . $name, 'content' => 'x']);
        $o->survey = $this->make(Survey::class, ['client_id' => $o->client->id, 'title' => 'Abfrage' . $name, 'content' => 'x', 'mandatory' => false, 'passwordConfirmationRequired' => false]);
        $o->position = $this->position($o, 'service_id', $o->service->id);
        $o->trainingPosition = $this->position($o, 'training_id', $o->training->id);
        $this->make(\App\Credit::class, ['position_id' => $o->trainingPosition->id, 'qualification_id' => $o->qualification->id, 'points' => 1]);
        $o->candidature = $this->make(PositionCandidature::class, ['user_id' => $o->member->id, 'position_id' => $o->position->id]);

        return $o;
    }

    private function make($class, array $attributes)
    {
        $model = new $class();
        $model->forceFill($attributes)->save();

        return $model;
    }

    private function position($o, $key, $id)
    {
        return $this->make(Position::class, [$key => $id, 'qualification_id' => $o->qualification->id, 'requiredposition' => false, 'comment' => '']);
    }

    private function serviceForm($o, array $extra = [])
    {
        return $extra + ['date' => '01 06 2030 10:00', 'comment' => 'neu', 'location' => 'neu', 'hastoauthorize' => 1,
            'qualification' => [$o->qualification->id], 'user' => ['null'], 'position_comment' => [''], 'position_required' => [0], 'position' => [$o->position->id]];
    }

    private function trainingForm($o, array $extra = [])
    {
        return $extra + ['date' => '01 06 2030 10:00', 'title' => 'neu', 'location' => 'neu', 'qualification' => [$o->qualification->id], 'position_comment' => [''], 'credit' => [1]];
    }

    private function refused($method, $url, array $data = [])
    {
        $this->actingAs($this->admin->fresh())->call($method, $url, $data)->assertStatus(402);
    }

    private function allowed($method, $url, array $data = [])
    {
        $response = $this->actingAs($this->admin->fresh())->call($method, $url, $data);
        $this->assertContains($response->status(), [200, 201, 302], $method . ' ' . $url . ' gives ' . $response->status());
        $response->assertSessionHasNoErrors();

        return $response;
    }

    public function test_service_of_another_client()
    {
        $this->prepare();
        $id = $this->foreign->service->id;
        $this->refused('GET', "/service/$id/edit");
        $this->refused('PUT', "/service/$id", $this->serviceForm($this->own));
        $this->refused('GET', "/service/$id/inform");
        $this->refused('POST', "/service/$id/inform/store", ['content' => 'x']);
        $this->refused('GET', "/service/$id/delete");
        $this->refused('GET', "/service/finalize/$id");
        $this->assertSame('DienstB', $this->foreign->service->fresh()->comment);
        $this->assertSame(0, \App\ServiceInformation::count());
    }

    public function test_own_service()
    {
        $this->prepare();
        $id = $this->own->service->id;
        $this->allowed('GET', "/service/$id/edit")->assertSee('DienstA');
        $this->allowed('PUT', "/service/$id", $this->serviceForm($this->own, ['user' => [$this->own->member->id]]));
        $this->assertSame('neu', $this->own->service->fresh()->comment);
        $this->assertEquals($this->own->member->id, $this->own->position->fresh()->user_id);
        $this->allowed('GET', "/service/$id/inform");
        $this->allowed('POST', "/service/$id/inform/store", ['content' => 'x']);
        $this->assertSame(1, \App\ServiceInformation::where(['service_id' => $id, 'client_id' => $this->own->client->id])->count());
    }

    public function test_positions_of_another_client_cannot_be_deleted_through_an_own_form()
    {
        $this->prepare();
        $ownSecond = $this->position($this->own, 'service_id', $this->own->service->id);
        $ownTraining = $this->position($this->own, 'training_id', $this->own->training->id);
        $foreign = [$this->foreign->position->id, $this->foreign->trainingPosition->id];

        $this->allowed('PUT', '/service/' . $this->own->service->id, $this->serviceForm($this->own, ['delete_position' => array_merge($foreign, [-1, $ownSecond->id])]));
        $this->allowed('PUT', '/training/' . $this->own->training->id, $this->trainingForm($this->own, ['delete_position' => array_merge($foreign, [-1, $ownTraining->id])]));

        $this->assertSame(2, Position::whereIn('id', $foreign)->count());
        $this->assertSame(1, PositionCandidature::where('id', $this->foreign->candidature->id)->count());
        $this->assertSame(0, Position::whereIn('id', [$ownSecond->id, $ownTraining->id])->count());
    }

    public function test_only_members_can_be_assigned_to_a_service()
    {
        $this->prepare();
        $id = $this->own->service->id;
        $form = $this->serviceForm($this->own, ['user' => [$this->foreign->member->id]]);
        $this->refused('PUT', "/service/$id", $form);
        $this->assertSame('DienstA', $this->own->service->fresh()->comment);
        $count = Service::count();
        $this->refused('POST', '/service', $form + ['dateEnd' => '01 06 2030 12:00']);
        $this->assertSame($count, Service::count());

        //who left the client but is still in the service does not block changes
        $this->own->position->user_id = $this->own->member->id;
        $this->own->position->save();
        Client_user::where('user_id', $this->own->member->id)->delete();
        $this->allowed('PUT', "/service/$id", $this->serviceForm($this->own, ['user' => [$this->own->member->id]]));
    }

    public function test_news()
    {
        $this->prepare();
        $id = $this->foreign->news->id;
        $this->refused('GET', "/news/$id/edit");
        $this->refused('PUT', "/news/$id", ['title' => 'neu', 'content' => 'neu']);
        $this->refused('DELETE', "/news/$id");
        $this->refused('GET', "/news/$id/delete");
        $this->assertSame('NewsB', $this->foreign->news->fresh()->title);

        $id = $this->own->news->id;
        $this->allowed('GET', "/news/$id/edit");
        $this->allowed('PUT', "/news/$id", ['title' => 'neu', 'content' => 'neu']);
        $this->assertSame('neu', $this->own->news->fresh()->title);
        $this->allowed('GET', "/news/$id/delete");
        $this->assertNull(News::find($id));
    }

    public function test_training()
    {
        $this->prepare();
        $id = $this->foreign->training->id;
        $this->refused('GET', "/training/$id/edit");
        $this->refused('PUT', "/training/$id", $this->trainingForm($this->own));
        $this->refused('GET', "/training/$id/delete");
        $this->assertSame('FortbildungB', $this->foreign->training->fresh()->title);

        $id = $this->own->training->id;
        $this->allowed('GET', "/training/$id/edit");
        $this->allowed('PUT', "/training/$id", $this->trainingForm($this->own));
        $this->assertSame('neu', $this->own->training->fresh()->title);
        $this->allowed('GET', "/training/$id/delete");
        $this->assertNull(Training::find($id));
    }

    public function test_survey()
    {
        $this->prepare();
        $id = $this->foreign->survey->id;
        $this->refused('GET', "/survey/$id");
        $this->refused('GET', "/survey/$id/edit");
        $this->refused('PUT', "/survey/$id", ['title' => 'neu', 'content' => 'neu']);
        $this->refused('DELETE', "/survey/$id");
        $this->assertSame('AbfrageB', $this->foreign->survey->fresh()->title);

        $id = $this->own->survey->id;
        $this->allowed('GET', "/survey/$id/edit");
        $this->refused('PUT', "/survey/$id", ['title' => 'neu', 'content' => 'neu', 'qualification_id' => $this->foreign->qualification->id]);
        $this->refused('POST', '/survey', ['title' => 'neu', 'content' => 'neu', 'qualification_id' => $this->foreign->qualification->id]);
        $this->allowed('PUT', "/survey/$id", ['title' => 'neu', 'content' => 'neu', 'qualification_id' => $this->own->qualification->id]);
        $this->assertEquals($this->own->qualification->id, $this->own->survey->fresh()->qualification_id);
        $this->allowed('PUT', "/survey/$id", ['title' => 'neu', 'content' => 'neu', 'qualification_id' => -1]);
        $this->assertNull($this->own->survey->fresh()->qualification_id);
        $this->allowed('DELETE', "/survey/$id");
        $this->assertNull(Survey::find($id));
    }

    public function test_admin_sees_votes_only_in_the_own_client()
    {
        $this->prepare();
        $this->allowed('GET', '/survey/' . $this->own->survey->id)->assertViewHas('isAdmin', true);
        //plain member of the other client
        Client_user::create(['client_id' => $this->foreign->client->id, 'user_id' => $this->admin->id, 'isAdmin' => false])->forceFill(['approved' => true])->save();
        $this->allowed('GET', '/survey/' . $this->foreign->survey->id)->assertViewHas('isAdmin', false);
    }

    public function test_positions()
    {
        $this->prepare();
        $user = $this->foreign->member->id;
        foreach ([$this->foreign->position->id, $this->foreign->trainingPosition->id] as $id) {
            $this->refused('POST', "/position/$id/subscribe_user/$user");
            $this->refused('POST', "/position/$id/unsubscribe_user/$user");
            $this->refused('POST', "/position/$id/position_user");
        }
        $candidature = $this->foreign->candidature->id;
        $this->refused('POST', "/position/$candidature/authorize");
        $this->refused('POST', "/position/$candidature/deauthorize");
        $this->assertNull($this->foreign->position->fresh()->user_id);
        $this->assertNotNull(PositionCandidature::find($candidature));
        $this->assertSame(0, Training_user::count());

        $user = $this->own->member->id;
        $id = $this->own->trainingPosition->id;
        $this->allowed('POST', "/position/$id/subscribe_user/$user");
        $this->assertSame(1, Training_user::where('user_id', $user)->count());
        $this->allowed('POST', '/position/' . $this->own->candidature->id . '/authorize');
        $this->assertEquals($user, $this->own->position->fresh()->user_id);
    }

    /** Admin in A, plain member in B: no admin shortcut around the qualification in B. */
    public function test_admin_rights_do_not_count_in_another_client()
    {
        $this->prepare();
        Client_user::create(['client_id' => $this->foreign->client->id, 'user_id' => $this->admin->id, 'isAdmin' => false])->forceFill(['approved' => true])->save();
        foreach ([$this->foreign->position->id, $this->foreign->trainingPosition->id] as $id) {
            $this->assertSame('false', $this->allowed('POST', "/position/$id/subscribe")->getContent());
        }
        $this->assertSame(0, Training_user::count());
        $this->assertSame(0, PositionCandidature::where('user_id', $this->admin->id)->count());
    }

    public function test_editor_needs_an_approved_membership()
    {
        $this->prepare();
        $this->own->member->refresh();
        Client_user::where('user_id', $this->own->member->id)->update(['isTrainingEditor' => true]);
        $this->actingAs($this->own->member)->get('/training/' . $this->own->training->id . '/edit')->assertOk();

        Client_user::create(['client_id' => $this->foreign->client->id, 'user_id' => $this->own->member->id, 'isAdmin' => false])
            ->forceFill(['isTrainingEditor' => true, 'approved' => false])->save();
        $trainingUser = $this->make(Training_user::class, ['training_id' => $this->foreign->training->id, 'position_id' => $this->foreign->trainingPosition->id, 'user_id' => $this->foreign->member->id]);
        $this->actingAs($this->own->member)->get('/training/' . $this->foreign->training->id . '/edit')->assertStatus(402);
        $this->actingAs($this->own->member)->get('/training/training_user/' . $trainingUser->id . '/delete')->assertStatus(402);
        $this->assertNotNull(Training_user::find($trainingUser->id));
    }

    /** The link in the mail works for an admin of several clients, whatever client is selected. */
    public function test_authorize_with_another_client_selected()
    {
        $this->prepare();
        Client_user::create(['client_id' => $this->foreign->client->id, 'user_id' => $this->admin->id, 'isAdmin' => true])->forceFill(['approved' => true])->save();
        $this->allowed('GET', '/position/' . $this->foreign->candidature->id . '/authorize');
        $this->assertEquals($this->foreign->member->id, $this->foreign->position->fresh()->user_id);
    }

    public function test_candidature_is_reported_to_the_client_of_the_service()
    {
        $this->prepare();
        $user = $this->own->member;
        Client_user::create(['client_id' => $this->foreign->client->id, 'user_id' => $user->id, 'isAdmin' => false])->forceFill(['approved' => true])->save();
        $this->make(\App\Qualification_user::class, ['user_id' => $user->id, 'qualification_id' => $this->foreign->qualification->id]);
        $this->actingAs($user->fresh())->post('/position/' . $this->foreign->position->id . '/subscribe')->assertSuccessful();
        Event::assertDispatched(\App\Events\NewPositioncandidature::class, fn ($e) => collect(get_object_vars($e))->contains(fn ($v) => $v instanceof \App\Client && $v->id == $this->foreign->client->id));
    }
}
