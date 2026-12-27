<?php

namespace Tests\Feature;

use App\Client_user;
use App\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** An application for a client gives no access to it before it is approved. */
class ForeignClientTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $own;
    private $other;
    private $user;

    private function prepare()
    {
        Event::fake();
        $this->own = $this->makeClient('A');
        $this->other = $this->makeClient('B');
        $this->user = $this->makeMember($this->own);
        $service = new Service(['date' => now()->addDay(), 'comment' => 'Dienst-nur-B', 'location' => 'Ort']);
        $service->client_id = $this->other->id;
        $service->save();
        $this->actingAs($this->user)->get('/client/' . $this->other->id . '/apply')->assertStatus(405); //never by link
        $this->actingAs($this->user)->post('/client/' . $this->other->id . '/apply')->assertRedirect();
    }

    private function services()
    {
        return $this->actingAs($this->user->fresh())->get('/service');
    }

    public function test_applicant_cannot_switch_to_the_client()
    {
        $this->prepare();
        $this->actingAs($this->user)->put('/user/' . $this->user->id, ['currentclient_id' => $this->other->id])->assertRedirect();
        $this->actingAs($this->user->fresh())->get('/changeclient/' . $this->other->id)->assertRedirect();
        $this->assertEquals($this->own->id, $this->user->fresh()->currentclient_id);
        $this->services()->assertOk()->assertDontSee('Dienst-nur-B');
    }

    public function test_applicant_is_moved_back_and_sees_nothing_without_any_approval()
    {
        $this->prepare();
        $this->user->currentclient_id = $this->other->id;
        $this->user->save();
        $this->services()->assertOk()->assertDontSee('Dienst-nur-B');
        $this->assertEquals($this->own->id, $this->user->fresh()->currentclient_id);

        Client_user::where(['client_id' => $this->own->id, 'user_id' => $this->user->id])->delete();
        $this->services()->assertStatus(404)->assertDontSee('Dienst-nur-B');
    }

    public function test_no_dates_or_votes_of_the_other_client()
    {
        $this->prepare();
        $survey = new \App\Survey();
        $survey->forceFill(['client_id' => $this->other->id, 'title' => 'B', 'content' => 'x', 'dateStart' => now()->subDay(), 'dateEnd' => now()->addDay(), 'mandatory' => false, 'passwordConfirmationRequired' => false])->save();

        $this->actingAs($this->user)->get('/holiday/storeservice/' . Service::first()->id)->assertStatus(402);
        $this->actingAs($this->user)->post('/survey/vote/' . $survey->id, ['submit' => 'accept'])->assertStatus(402);
        $this->actingAs($this->user)->get('/survey/postpone/' . $survey->id)->assertStatus(402);
        $this->assertSame(0, \App\Holiday::count() + \App\Survey_user::count());
    }

    public function test_admin_rights_need_an_approved_membership()
    {
        $this->prepare();
        Client_user::where(['client_id' => $this->other->id, 'user_id' => $this->user->id])->update(['isAdmin' => true]);
        $this->actingAs($this->user)->get('/client/' . $this->other->id . '/edit')->assertStatus(402);
    }

    public function test_apply_page_uses_forms()
    {
        $this->prepare();
        $this->actingAs($this->user)->get('/clientapply')->assertOk()->assertSee('/client/' . $this->other->id . '/apply/revert"', false)->assertSee('name="_token"', false);
    }

    public function test_access_after_approval()
    {
        $this->prepare();
        Client_user::where(['client_id' => $this->other->id, 'user_id' => $this->user->id])->update(['approved' => true]);
        $this->actingAs($this->user->fresh())->get('/changeclient/' . $this->other->id)->assertRedirect();
        $this->services()->assertOk()->assertSee('Dienst-nur-B');
    }
}
