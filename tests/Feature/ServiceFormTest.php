<?php

namespace Tests\Feature;

use App\Events\PositionAuthorized;
use App\Position;
use App\PositionCandidature;
use App\Qualification;
use App\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The admin sets up qualifications and saves services with their positions. */
class ServiceFormTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private $client;
    private $admin;

    private function prepare()
    {
        Event::fake([PositionAuthorized::class]);
        $this->client = $this->makeClient('A');
        $this->admin = $this->makeMember($this->client, true);
    }

    /** Form of a service, every row is [qualification, user or null, comment, required, position when it exists]. */
    private function form(array $rows, array $extra = [])
    {
        return $extra + [
            'date' => $this->formDate('2035-06-01 10:00'), 'comment' => 'Dienst', 'location' => 'Ort', 'hastoauthorize' => 1,
            'qualification' => array_map(fn ($row) => $row[0]->id, $rows),
            'user' => array_map(fn ($row) => $row[1] ? $row[1]->id : 'null', $rows),
            'position_comment' => array_column($rows, 2),
            'position_required' => array_column($rows, 3),
            'position' => array_map(fn ($position) => $position->id, array_column($rows, 4)),
        ];
    }

    private function assertInformed(array $users)
    {
        $informed = Event::dispatched(PositionAuthorized::class)->map(fn ($event) => $event[0]->position->user_id);
        $this->assertEquals(array_map(fn ($user) => $user->id, $users), $informed->all());
    }

    public function test_default_qualification_fills_the_form_of_a_new_service()
    {
        $this->prepare();
        $this->actingAs($this->admin)->post('/qualification', ['name' => 'Standard', 'short' => 'ST', 'isservicedefault' => 1, 'defaultcount' => 2, 'defaultrequiredasposition' => 1])->assertRedirect('/qualification');
        $this->actingAs($this->admin)->post('/qualification', ['name' => 'Extra', 'short' => 'EX', 'isservicedefault' => 0, 'defaultcount' => 3, 'defaultrequiredasposition' => 0])->assertRedirect('/qualification');
        $default = Qualification::where(['client_id' => $this->client->id, 'name' => 'Standard', 'isservicedefault' => true, 'defaultcount' => 2, 'defaultrequiredasposition' => true])->firstOrFail();
        $this->assertTrue(Qualification::where(['client_id' => $this->client->id, 'name' => 'Extra', 'isservicedefault' => false])->exists());

        $positions = $this->get('/service/create')->assertOk()->viewData('positions');
        $this->assertEquals([[$default->id, 1], [$default->id, 1]], $positions->map(fn ($p) => [$p->qualification_id, $p->requiredposition])->all());
    }

    public function test_edit_qualification()
    {
        $this->prepare();
        $qualification = $this->makeQualification($this->client, 'Alt');
        $this->actingAs($this->admin)->get('/qualification/' . $qualification->id . '/edit')->assertOk()->assertSee('value="Alt"', false);
        $data = ['id' => $qualification->id, 'name' => 'Neu', 'short' => 'N', 'isservicedefault' => 1, 'defaultcount' => 1, 'defaultrequiredasposition' => 0];
        $this->post('/qualification', $data)->assertRedirect('/qualification');
        $this->assertDatabaseHas('qualifications', $data + ['client_id' => $this->client->id]);
        $this->assertSame(1, Qualification::count());

        $foreign = $this->makeQualification($this->makeClient('B'), 'Fremd');
        $this->post('/qualification', ['id' => $foreign->id] + $data)->assertStatus(402);
        $this->assertSame('Fremd', $foreign->fresh()->name);
    }

    public function test_create_service_without_approval_and_with_several_positions()
    {
        $this->prepare();
        $default = $this->makeQualification($this->client, 'Standard', ['isservicedefault' => true, 'defaultcount' => 1]);
        $extra = $this->makeQualification($this->client, 'Extra');
        $member = $this->makeMember($this->client);

        $this->actingAs($this->admin)->post('/service', $this->form([[$default, null, 'frei', 1], [$extra, $member, 'besetzt', 0]], ['hastoauthorize' => 0]))
            ->assertRedirect()->assertSessionHas('successmessage');

        $service = Service::where('client_id', $this->client->id)->firstOrFail();
        $this->assertEquals(0, $service->hastoauthorize);
        $this->assertSame(2, $service->positions()->count());
        $this->assertDatabaseHas('positions', ['service_id' => $service->id, 'qualification_id' => $default->id, 'user_id' => null, 'comment' => 'frei', 'requiredposition' => 1]);
        $this->assertDatabaseHas('positions', ['service_id' => $service->id, 'qualification_id' => $extra->id, 'user_id' => $member->id, 'comment' => 'besetzt', 'requiredposition' => 0]);
        $this->assertInformed([$member]);
    }

    public function test_add_positions_to_a_service()
    {
        $this->prepare();
        $qualification = $this->makeQualification($this->client, 'WF');
        $service = $this->makeService($this->client);
        $old = $this->makePosition($service, $qualification);
        [$first, $second] = [$this->makeMember($this->client), $this->makeMember($this->client)];

        $this->actingAs($this->admin)->put('/service/' . $service->id, $this->form([
            [$qualification, null, '', 0, $old],
            [$qualification, null, 'frei', 1],
            [$qualification, $first, 'eins', 0],
            [$qualification, $second, 'zwei', 0],
        ]))->assertRedirect('/service');

        $this->assertEquals([[null, null], [null, 'frei'], [$first->id, 'eins'], [$second->id, 'zwei']],
            $service->positions()->orderBy('id')->get()->map(fn ($p) => [$p->user_id, $p->comment ?: null])->all());
        $this->assertInformed([$first, $second]);
    }

    public function test_change_a_position_and_its_user()
    {
        $this->prepare();
        [$old, $new] = [$this->makeQualification($this->client, 'Alt'), $this->makeQualification($this->client, 'Neu')];
        [$first, $second] = [$this->makeMember($this->client), $this->makeMember($this->client)];
        $service = $this->makeService($this->client);
        $position = $this->makePosition($service, $old, ['user_id' => $first->id]);
        $this->make(PositionCandidature::class, ['user_id' => $second->id, 'position_id' => $position->id]);
        $url = '/service/' . $service->id;

        //comment and required are changed without a mail
        $this->actingAs($this->admin)->put($url, $this->form([[$old, $first, 'neu', 1, $position]]))->assertRedirect('/service');
        $this->assertDatabaseHas('positions', ['id' => $position->id, 'qualification_id' => $old->id, 'user_id' => $first->id, 'comment' => 'neu', 'requiredposition' => 1]);
        $this->assertInformed([]);

        $this->put($url, $this->form([[$new, $second, 'neu', 1, $position]]))->assertRedirect('/service');
        $this->assertDatabaseHas('positions', ['id' => $position->id, 'qualification_id' => $new->id, 'user_id' => $second->id]);
        $this->assertInformed([$second]);
        $this->assertSame(0, PositionCandidature::count());

        //nobody is informed about a position that is free again
        $this->put($url, $this->form([[$new, null, 'neu', 1, $position]]))->assertRedirect('/service');
        $this->assertNull(Position::find($position->id)->user_id);
        $this->assertInformed([$second]);
    }
}
