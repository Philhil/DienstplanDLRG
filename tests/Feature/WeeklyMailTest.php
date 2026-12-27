<?php

namespace Tests\Feature;

use App\Mail\WachplanToMail;
use App\Position;
use App\Qualification;
use App\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Every client chooses which services the weekly mail contains. */
class WeeklyMailTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $client;
    private $admin;
    private $qualification;

    private function prepare($content = null)
    {
        $this->client = $this->makeClient('A');
        $this->client->update(['weeklyServiceviewEmail' => true] + ($content ? ['weeklyServiceviewContent' => $content] : []));
        $this->admin = $this->makeMember($this->client, true);
        $this->qualification = new Qualification(['name' => 'Wachführer', 'short' => 'WF', 'isservicedefault' => true, 'defaultcount' => 1, 'defaultrequiredasposition' => true]);
        $this->qualification->client_id = $this->client->id;
        $this->qualification->save();
    }

    private function service($comment, $days, $required, $taken, $client = null)
    {
        $service = new Service(['date' => today()->addDays($days), 'comment' => $comment]);
        $service->client_id = ($client ?? $this->client)->id;
        $service->save();
        $position = new Position();
        $position->forceFill(['service_id' => $service->id, 'qualification_id' => $this->qualification->id,
            'requiredposition' => $required, 'user_id' => $taken ? $this->admin->id : null])->save();

        return $position;
    }

    private function threeServices($days = 3)
    {
        $this->service('voll', $days, true, true);
        $this->service('optional-offen', $days + 1, false, false);
        $this->service('pflicht-offen', $days + 2, true, false);
    }

    /** Really sends through a mailer that only collects, and returns the services in the attached plans. */
    private function runCommand()
    {
        config(['mail.default' => 'array']);
        Mail::purge('array');
        $plans = [];
        View::composer('email.serviceslist', function ($view) use (&$plans) {
            $plans[] = $view->getData()['services']->pluck('comment')->all();
        });
        $this->artisan('SendServicePDF')->assertExitCode(0);
        $this->assertCount(count($plans), $this->sent());

        return $plans;
    }

    private function sent()
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    public function test_all_services_by_default()
    {
        $this->prepare();
        $this->assertSame('all', DB::table('clients')->value('weeklyServiceviewContent'));
        $this->threeServices();
        $this->service('in-einem-Monat', 30, true, true);

        $this->assertSame([['voll', 'optional-offen', 'pflicht-offen', 'in-einem-Monat']], $this->runCommand());
        $message = $this->sent()[0]->getOriginalMessage();
        $this->assertStringContainsString('der aktuelle Dienstplan', $message->getHtmlBody());
        $this->assertStringStartsWith('%PDF', $message->getAttachments()[0]->getBody());
    }

    public function test_only_open_positions()
    {
        $this->prepare('open');
        $this->threeServices();
        $this->service('spaeter-offen', 30, true, false);
        $this->service('spaeter-voll', 31, true, true);
        $this->assertSame([['optional-offen', 'pflicht-offen', 'spaeter-offen']], $this->runCommand());
        $this->assertStringContainsString('mit offenen Positionen', $this->sent()[0]->getOriginalMessage()->getHtmlBody());
    }

    public function test_only_open_required_positions()
    {
        $this->prepare('open_required');
        $this->threeServices();
        $this->assertSame([['pflicht-offen']], $this->runCommand());
        $this->assertStringContainsString('mit offenen Pflicht-Positionen', $this->sent()[0]->getOriginalMessage()->getHtmlBody());
    }

    public function test_no_mail_if_nothing_matches()
    {
        $this->prepare('open_required');
        $this->service('voll', 3, true, true);
        $this->service('optional-offen', 4, false, false);
        $this->service('erst-in-einem-Monat', 30, true, false);
        $this->service('gestern', -1, true, false);
        $this->service('fremd', 3, true, false, $this->makeClient('B'));
        $this->assertSame([], $this->runCommand());

        $this->client->update(['weeklyServiceviewContent' => 'open']);
        $this->assertNotEmpty($this->runCommand());

        $this->client->update(['weeklyServiceviewEmail' => false]);
        $this->assertSame([], $this->runCommand());
    }

    public function test_no_mail_if_the_last_position_is_taken_while_it_waits()
    {
        $this->prepare('open_required');
        $position = $this->service('pflicht-offen', 3, true, false);
        $mail = new WachplanToMail($this->client, 'open_required');
        $position->user_id = $this->admin->id;
        $position->save();

        config(['mail.default' => 'array']);
        Mail::to('a@example.com')->send($mail);
        $this->assertCount(0, $this->sent());
    }

    public function test_manual_sending_keeps_the_full_plan()
    {
        $this->prepare('open_required');
        $this->service('voll', 3, true, true);
        config(['mail.default' => 'array']);
        $this->actingAs($this->admin)->post('/sendServicePDF')->assertRedirect();
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('der aktuelle Dienstplan', $this->sent()[0]->getOriginalMessage()->getHtmlBody());
    }

    private function save($user, $client, array $changes)
    {
        return $this->actingAs($user)->put('/client/' . $client->id, $changes + [
            'name' => $client->name, 'seasonStart' => '01.01', 'weeklyServiceviewEmail' => 1, 'mailSenderName' => 'Dienstplan',
            'mailReplyAddress' => 'dienstplan@example.com', 'defaultServiceStart' => '10:00', 'defaultServiceEnd' => '19:00',
        ]);
    }

    public function test_setting_in_the_client_form()
    {
        $this->prepare();
        $this->actingAs($this->admin)->get('/client/' . $this->client->id)->assertOk()->assertSee('Nur Dienste mit offenen Pflicht-Positionen');

        $this->save($this->admin, $this->client, ['weeklyServiceviewContent' => 'open'])->assertOk()->assertSee('<option value="open" selected="selected">', false);
        $this->assertSame('open', $this->client->fresh()->weeklyServiceviewContent);

        foreach (['x', '', ['open']] as $wrong) {
            $this->save($this->admin, $this->client, ['weeklyServiceviewContent' => $wrong])->assertSessionHasErrors('weeklyServiceviewContent');
        }
        $this->save($this->makeMember($this->client), $this->client, ['weeklyServiceviewContent' => 'all'])->assertStatus(402);
        $this->assertSame('open', $this->client->fresh()->weeklyServiceviewContent);

        $other = $this->makeClient('B');
        $this->save($this->admin, $this->client, ['name' => 'B'])->assertSessionHasErrors('name'); //name of another client
        $this->save($this->admin, $other, ['weeklyServiceviewContent' => 'open'])->assertStatus(402);
        $this->assertSame('all', $other->fresh()->weeklyServiceviewContent);
    }
}
