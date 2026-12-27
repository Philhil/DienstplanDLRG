<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Mail\NewsToMail;
use App\News;
use App\Qualification;
use App\Qualification_user;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** News for some qualifications: only their users get the mail, the list shows it to everybody. */
class NewsQualificationTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $client;
    private $admin;
    private $qualified;
    private $qualification;

    private function prepare()
    {
        Mail::fake();
        $this->client = $this->makeClient('A');
        $this->admin = $this->makeMember($this->client, true);
        $this->qualified = $this->makeMember($this->client);
        $this->qualification = $this->qualification($this->client, 'Wachführer');
        $this->qualify($this->qualified);
    }

    private function qualification(Client $client, $name)
    {
        $qualification = new Qualification(['name' => $name, 'short' => 'X', 'isservicedefault' => true, 'defaultcount' => 1, 'defaultrequiredasposition' => true]);
        $qualification->client_id = $client->id;
        $qualification->save();

        return $qualification;
    }

    private function qualify($user, $qualification = null)
    {
        Qualification_user::create(['qualification_id' => ($qualification ?? $this->qualification)->id, 'user_id' => $user->id]);
    }

    private function send($qualification_ids, $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->post('/news', ['title' => 'Titel', 'content' => 'Text', 'qualification_ids' => $qualification_ids]);
    }

    private function useMailinglist()
    {
        $this->client->update(['isMailinglistCommunication' => true, 'mailinglistAddress' => 'liste@example.com']);
    }

    private function assertMailsTo(array $addresses)
    {
        $sent = Mail::queued(NewsToMail::class)->map(fn ($mail) => $mail->to[0]['address'])->sort()->values()->all();
        sort($addresses);
        $this->assertSame($addresses, $sent);
    }

    public function test_only_approved_members_with_the_qualification_get_one_mail()
    {
        $this->prepare();
        $this->qualify($this->qualified); //assigned twice
        $applicant = $this->makeMember($this->client);
        $this->qualify($applicant);
        Client_user::where('user_id', $applicant->id)->update(['approved' => false]);
        $this->qualify($this->makeMember($this->makeClient('B')));

        $this->send([$this->qualification->id])->assertRedirect();

        $this->assertMailsTo([$this->qualified->email]);
        $this->assertEquals([$this->qualification->id], News::first()->qualifications->modelKeys());
    }

    public function test_several_qualifications_send_only_one_mail_to_each_user()
    {
        $this->prepare();
        $boat = $this->qualification($this->client, 'Bootsführer');
        $this->qualify($this->qualified, $boat); //has both
        $onlyWatch = $this->makeMember($this->client);
        $this->qualify($onlyWatch);
        $onlyBoat = $this->makeMember($this->client);
        $this->qualify($onlyBoat, $boat);
        $this->qualify($this->makeMember($this->client), $this->qualification($this->client, 'Taucher'));

        $this->send([$this->qualification->id, $boat->id, $boat->id])->assertRedirect();

        $this->assertMailsTo([$this->qualified->email, $onlyWatch->email, $onlyBoat->email]);
        $this->assertCount(2, News::first()->qualifications);
        $this->actingAs($onlyBoat)->get('/news')->assertOk()->assertSee('an: Bootsführer, Wachführer');
        $this->actingAs($onlyBoat)->get('/home')->assertOk()->assertSee('an: Bootsführer, Wachführer');
        $this->actingAs($this->admin)->get('/news/' . News::first()->id . '/edit')->assertOk()->assertSee('Bootsführer, Wachführer');

        $boat->delete();
        $this->actingAs($onlyBoat)->get('/news')->assertOk()->assertSee('an: Wachführer');
    }

    public function test_form_from_before_the_update_does_not_mail_everybody()
    {
        $this->prepare();
        $this->actingAs($this->admin)->from('/news/create')->followingRedirects()
            ->post('/news', ['title' => 'Titel', 'content' => 'Text', 'qualification_id' => $this->qualification->id])
            ->assertOk()->assertSee('Bitte die Empfänger noch einmal auswählen.');
        $this->assertSame(0, News::count());
        $this->assertMailsTo([]);

        $this->post('/news', ['title' => 'Titel', 'content' => 'Text', 'qualification_id' => ''])->assertRedirect('/news');
        $this->assertSame(1, News::count());
    }

    public function test_selection_stays_after_an_error()
    {
        $this->prepare();
        $boat = $this->qualification($this->client, 'Bootsführer');
        $html = $this->actingAs($this->admin)->withSession(['_old_input' => ['qualification_ids' => [(string) $boat->id]]])->get('/news/create')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="' . $boat->id . '"[^>]*selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="' . $this->qualification->id . '"[^>]*selected/', $html);
    }

    public function test_mailinglist_is_not_used_for_a_qualification()
    {
        $this->prepare();
        $this->useMailinglist();
        $this->send([$this->qualification->id])->assertRedirect();
        $this->assertMailsTo([$this->qualified->email]);
    }

    public function test_nobody_has_the_qualification()
    {
        $this->prepare();
        $this->useMailinglist();
        $this->send([$this->qualification($this->client, 'Taucher')->id])->assertRedirect();
        $this->assertMailsTo([]);
        $this->assertSame(1, News::count());
    }

    public function test_without_a_qualification_as_before()
    {
        $this->prepare();
        $this->send('')->assertRedirect();
        $this->assertMailsTo([$this->admin->email, $this->qualified->email]);
        $this->assertCount(0, News::first()->qualifications);

        Mail::fake();
        $this->useMailinglist();
        $this->actingAs($this->admin)->post('/news', ['title' => 'Titel', 'content' => 'Text'])->assertRedirect();
        $this->assertMailsTo(['liste@example.com']);
    }

    public function test_foreign_or_unknown_qualification_is_refused()
    {
        $this->prepare();
        $foreign = $this->qualification($this->makeClient('B'), 'Fremde-Quali');

        $this->send([$foreign->id])->assertStatus(402);
        $this->send([$this->qualification->id, $foreign->id])->assertStatus(402); //one of them is not allowed
        $this->send([$this->qualification->id, $foreign->id + 1000])->assertStatus(404);
        $this->send([0])->assertStatus(404);
        $this->send(['abc'])->assertSessionHasErrors('qualification_ids.0');
        $this->send([''])->assertSessionHasErrors('qualification_ids.0');
        $this->send($this->qualification->id)->assertSessionHasErrors('qualification_ids');
        $this->send([$this->qualification->id], $this->qualified)->assertStatus(402); //no admin

        $this->assertSame(0, News::count());
        $this->assertMailsTo([]);
        $this->actingAs($this->admin)->get('/news/create')->assertOk()->assertSee('Wachf&uuml;hrer', false)->assertDontSee('Fremde-Quali');
    }

    public function test_label_in_the_list_and_no_mail_on_update()
    {
        $this->prepare();
        $this->qualification->update(['name' => '<b>Wachführer</b>']);
        $this->send([$this->qualification->id]);
        $news = News::first();
        $other = $this->makeMember($this->client);
        $this->actingAs($other)->get('/news')->assertOk()->assertSee('Titel')->assertSee('an: <b>Wachführer</b>');
        $this->actingAs($other)->get('/home')->assertOk()->assertSee('Titel')->assertSee('an: <b>Wachführer</b>');

        Mail::fake();
        $this->actingAs($this->admin)->get('/news/' . $news->id . '/edit')->assertOk()->assertSee('<b>Wachführer</b>');
        $this->actingAs($this->admin)->put('/news/' . $news->id, ['title' => 'Neu', 'content' => 'Text', 'qualification_ids' => []])->assertRedirect();
        $this->assertMailsTo([]);
        $this->assertSame('Neu', $news->fresh()->title);
        $this->assertEquals([$this->qualification->id], $news->fresh()->qualifications->modelKeys());

        $this->qualification->delete();
        $this->assertCount(0, $news->fresh()->qualifications);
        $this->actingAs($other)->get('/news')->assertOk()->assertSee('Neu')->assertDontSee('an: ');
    }
}
