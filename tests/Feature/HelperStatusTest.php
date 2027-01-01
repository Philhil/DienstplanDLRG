<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Qualification;
use App\Qualification_user;
use App\Tag;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class HelperStatusTest extends TestCase
{
    use RefreshDatabase;

    private $client;
    private $otherClient;
    private $admin;
    private $rs;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('config:clear');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->client = $this->createClient('Bezirk');
        $this->otherClient = $this->createClient('Andere');
        $this->rs = $this->createQualification($this->client, 'RS');
        //Admin ist rot, damit er in keiner Zählung auftaucht
        $this->admin = $this->createHelper('Admin', 'red', ['isAdmin' => true]);
    }

    private function createClient($name)
    {
        return Client::create([
            'name' => $name, 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => false, 'mailSenderName' => 'Test', 'mailReplyAddress' => 'test@example.com',
            'module_training' => true, 'module_training_credit' => false, 'module_statistic' => true, 'module_survey' => true,
        ]);
    }

    private function createQualification($client, $short)
    {
        $qualification = new Qualification(['name' => $short . ' lang', 'short' => $short, 'isservicedefault' => false,
            'defaultcount' => 0, 'defaultrequiredasposition' => false]);
        $qualification->client_id = $client->id;
        $qualification->save();
        return $qualification;
    }

    private function assign($user, $client, $status, $attributes = [])
    {
        $membership = new Client_user(['client_id' => $client->id, 'user_id' => $user->id]);
        $membership->forceFill($attributes + ['approved' => true, 'activityStatus' => $status])->save();
        return $membership;
    }

    private function createHelper($name, $status, $attributes = [], $qualified = false)
    {
        $user = User::factory()->create(['name' => $name, 'first_name' => 'Vor' . $name, 'mobilenumber' => '+49 151 123',
            'currentclient_id' => $this->client->id]);
        $this->assign($user, $this->client, $status, $attributes);
        if ($qualified) {
            Qualification_user::create(['qualification_id' => $this->rs->id, 'user_id' => $user->id]);
        }
        return $user;
    }

    private function csv($parameters)
    {
        $response = $this->actingAs($this->admin)->post('/helper/export', $parameters)->assertStatus(200);
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = array_map(function ($line) {
            return str_getcsv($line, ';', '"', '');
        }, explode("\n", trim(substr($content, 3))));
        $header = array_shift($rows);
        return collect($rows)->map(function ($row) use ($header) {
            return array_combine($header, $row);
        });
    }

    public function test_NewMembershipIsGreenWithoutOrigin()
    {
        $user = User::factory()->create();
        $membership = Client_user::create(['client_id' => $this->client->id, 'user_id' => $user->id]);

        $this->assertSame('green', $membership->activityStatus);
        $this->assertSame('green', $membership->fresh()->activityStatus);
        $this->assertNull($membership->fresh()->helperOriginType);
    }

    public function test_ScopesRespectStatusApprovalAndClient()
    {
        $green = $this->createHelper('Gruen', 'green');
        $yellow = $this->createHelper('Gelb', 'yellow');
        $this->createHelper('Rot', 'red');
        $this->createHelper('Unbestaetigt', 'green', ['approved' => false]);

        //rot in dieser, grün in der anderen Gliederung
        $both = $this->createHelper('Beide', 'red');
        $this->assign($both, $this->otherClient, 'green');

        //freigegeben hier nicht, dort schon: Bedingungen dürfen sich nicht über Gliederungen vermischen
        $mixed = $this->createHelper('Gemischt', 'green', ['approved' => false]);
        $this->assign($mixed, $this->otherClient, 'red');

        $id = $this->client->id;
        $this->assertEquals([$green->id], User::activeInClient($id)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$green->id, $yellow->id], User::approvedInClient($id, Client_user::AVAILABLE_STATUSES)->pluck('id')->all());
        $this->assertEquals([$both->id], User::activeInClient($this->otherClient->id)->pluck('id')->all());
    }

    public function test_HelperListCounts()
    {
        $internal = ['helperOriginType' => 'internal', 'helperOriginName' => 'OG A'];
        $external = ['helperOriginType' => 'external', 'helperOriginName' => 'OG B'];
        $this->createHelper('A', 'green', $internal, true);
        $this->createHelper('B', 'green', $external, true);
        $this->createHelper('C', 'yellow', $external, true);
        $this->createHelper('D', 'red', $external, true);
        $this->createHelper('E', 'green', ['approved' => false] + $internal, true);
        $this->createHelper('F', 'green');

        $response = $this->actingAs($this->admin)->get('/helper')->assertStatus(200);
        //Admin und D sind rot
        $this->assertEquals(['green' => 3, 'yellow' => 1, 'red' => 2], $response->viewData('status_counts'));
        $this->assertEquals(['internal' => 1, 'external' => 2, 'unknown' => 1], $response->viewData('origin_type_counts'));

        $rs = $response->viewData('qualifications')->first();
        $this->assertEquals([2, 1, 3, 2], [$rs->counts['green'], $rs->counts['yellow'], $rs->total, $rs->external]);
        $this->assertEquals(['OG A' => 1, 'OG B' => 2, 'nicht erfasst' => 1],
            $response->viewData('origins')->pluck('total', 'name')->all());

        $filtered = $this->actingAs($this->admin)->get('/helper?origin_type=external&origin=OG+B')->assertStatus(200);
        $this->assertEquals(['green' => 1, 'yellow' => 1, 'red' => 1], $filtered->viewData('status_counts'));
        $unknown = $this->actingAs($this->admin)->get('/helper?origin_type=unknown')->assertStatus(200);
        $this->assertEquals(['green' => 1, 'yellow' => 0, 'red' => 1], $unknown->viewData('status_counts'));
    }

    public function test_StatisticCountsOnlyActiveHelpers()
    {
        $this->createHelper('A', 'green', [], true);
        $this->createHelper('B', 'yellow', [], true);
        $this->createHelper('C', 'red', [], true);
        $this->createHelper('D', 'green', ['approved' => false], true);

        $stats = $this->actingAs($this->admin)->get('/statistic')->assertStatus(200)->viewData('total');
        $this->assertEquals(1, $stats['active']);
        $this->assertEquals(1, $this->get('/statistic?view=staff')->assertStatus(200)->viewData('staff')->first()->helpers);
    }

    public function test_ExportContainsOnlyHelpersOfSelectedStatus()
    {
        $this->createHelper('Gruen', 'green', ['helperOriginType' => 'internal', 'helperOriginName' => 'OG Ä; "B"'], true);
        $this->createHelper('Gelb', 'yellow');
        $this->createHelper('Rot', 'red', [], true);

        $green = $this->csv(['include_yellow' => 0]);
        $this->assertEquals([[
            'schema_version' => '2', 'einsatz_gliederung' => 'Bezirk', 'nachname' => 'Gruen', 'vorname' => 'VorGruen',
            'mobilnummer' => '+49 151 123', 'aktivstatus_ampel' => 'green',
            'herkunftstyp' => 'intern', 'herkunft_gliederung' => 'OG Ä; "B"', 'qualifikationen' => 'RS', 'tags' => '',
        ]], $green->all());

        $this->assertEquals(['Gelb', 'Gruen'], $this->csv(['include_yellow' => 1])->pluck('nachname')->all());
        $this->assertEquals(['Gruen'], $this->csv(['include_yellow' => 1, 'qualification_id' => $this->rs->id])->pluck('nachname')->all());
        $this->assertEquals(['Gelb'], $this->csv(['include_yellow' => 1, 'origin_type' => 'unknown'])->pluck('nachname')->all());

        $logs = ActivityLog::where('action', 'helper.export')->orderBy('id')->get();
        $this->assertCount(4, $logs);
        $this->assertSame($this->admin->id, $logs->first()->actor_id);
        $this->assertSame('CSV nur aktiv, 1 Person(en)', $logs->first()->changes['export']['new']);
        $this->actingAs($this->admin)->get('/helper')->assertSee('Letzter Export')->assertSee('VorAdmin Admin')
            ->assertSee($logs->last()->changes['export']['new']);
    }

    /** The filter takes persons with at least one of the tags. Internal tags are in the file too. */
    public function test_ExportContainsTagsAndFiltersByThem()
    {
        [$boat, $board, $foreign] = array_map(function ($tag) {
            $tag = (new Tag)->forceFill($tag + ['color' => 'bg-red', 'internal' => false, 'client_id' => $this->client->id]);
            $tag->save();
            return $tag;
        }, [['name' => 'Boot', 'sortorder' => 1], ['name' => 'Vorstand', 'sortorder' => 2, 'internal' => true], ['name' => 'Fremd', 'sortorder' => 1, 'client_id' => $this->otherClient->id]]);
        foreach (['A' => [$board->id, $boat->id], 'B' => [$board->id], 'C' => []] as $name => $tags) {
            $user = $this->createHelper($name, 'green');
            $user->clientUserOf($this->client->id)->tags()->attach($tags);
            //tags in another client do not count
            $this->assign($user, $this->otherClient, 'green')->tags()->attach($foreign->id);
        }

        $this->assertSame(['A' => 'Boot|Vorstand', 'B' => 'Vorstand', 'C' => ''], $this->csv([])->pluck('tags', 'nachname')->all());
        $this->assertSame(['A'], $this->csv(['tags' => [$boat->id]])->pluck('nachname')->all());
        $this->assertSame(['A', 'B'], $this->csv(['tags' => [$boat->id, $board->id]])->pluck('nachname')->all());
        $this->assertSame('CSV nur aktiv, 2 Person(en), Tags: Boot oder Vorstand', ActivityLog::where('action', 'helper.export')->latest('id')->first()->changes['export']['new']);
        $this->post('/helper/export', ['tags' => [$foreign->id]])->assertStatus(402);
        $this->get('/helper')->assertSee('export_tags')->assertSee('Tags (auch interne)');

        //the superadmin exports without tags if they are no admin of the client
        $this->admin = User::factory()->create(['role' => 'admin', 'currentclient_id' => $this->client->id]);
        $this->assign($this->admin, $this->client, 'red');
        $this->assertSame(['', '', ''], $this->csv(['tags' => [$boat->id]])->pluck('tags')->all());
    }

    public function test_ExportEscapesFormulas()
    {
        $this->createHelper('=HYPERLINK("http://example.com")', 'green');

        $this->assertSame('\'=HYPERLINK("http://example.com")', $this->csv([])->first()['nachname']);
    }

    public function test_ExportRejectsInvalidParameters()
    {
        $foreign = $this->createQualification($this->otherClient, 'X');

        $this->actingAs($this->admin)->post('/helper/export', ['include_yellow' => 'x'])->assertSessionHasErrors('include_yellow');
        $this->actingAs($this->admin)->post('/helper/export', ['qualification_id' => $foreign->id])
            ->assertSessionHasErrors('qualification_id');
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_AdminCanChangeStatusAndOrigin()
    {
        $user = $this->createHelper('A', 'yellow');
        $data = ['activityStatus' => 'green', 'reason' => 'Elternzeit vorbei', 'helperOriginType' => 'external',
            'helperOriginName' => 'OG B', 'helperOriginContact' => 'Frau X'];

        $this->actingAs($this->admin)->put('/helper/' . $user->id, $data)->assertRedirect('/user/' . $user->id . '/edit');

        $membership = Client_user::where('user_id', $user->id)->first();
        $this->assertSame(['green', 'external', 'OG B', 'Frau X'], [$membership->activityStatus,
            $membership->helperOriginType, $membership->helperOriginName, $membership->helperOriginContact]);

        $log = ActivityLog::aboutUser($user->id)->where('action', 'helper.status')->first();
        $this->assertSame(['gelegentlich aktiv', 'aktiv', 'Elternzeit vorbei', $this->admin->id, $this->client->id],
            [$log->changes['activityStatus']['old'], $log->changes['activityStatus']['new'], $log->reason, $log->actor_id, $log->client_id]);
        $this->assertSame(1, ActivityLog::where('action', 'helper.origin')->count());

        //unverändert speichern: kein Grund nötig, kein neuer Eintrag
        $this->actingAs($this->admin)->put('/helper/' . $user->id, ['reason' => null] + $data)->assertSessionHasNoErrors();
        $this->assertSame(2, ActivityLog::count());

        $this->actingAs($this->admin)->get('/user/' . $user->id . '/edit')->assertStatus(200)
            ->assertSee('Elternzeit vorbei')->assertSee('OG B (extern), Ansprechpartner: Frau X')->assertSee('id="activity-logs"', false);
    }

    public function test_ReasonIsOptionalForOriginChange()
    {
        $user = $this->createHelper('A', 'green');
        $data = ['activityStatus' => 'green', 'helperOriginType' => 'internal'];

        $this->actingAs($this->admin)->put('/helper/' . $user->id, $data + ['helperOriginName' => 'OG A'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/helper/' . $user->id, $data + ['helperOriginName' => 'OG B', 'reason' => 'Umzug'])
            ->assertSessionHasNoErrors();

        $this->assertSame([null, 'Umzug'], ActivityLog::where('action', 'helper.origin')->orderBy('id')->pluck('reason')->all());
        $this->assertSame(0, ActivityLog::where('action', 'helper.status')->count());
    }

    public function test_StatusChangeRequiresReasonAndOrigin()
    {
        $user = $this->createHelper('A', 'green');

        $this->actingAs($this->admin)->put('/helper/' . $user->id, ['activityStatus' => 'red'])
            ->assertSessionHasErrors(['reason', 'helperOriginType', 'helperOriginName']);
        $this->actingAs($this->admin)->put('/helper/' . $user->id, ['activityStatus' => 'blue'])
            ->assertSessionHasErrors('activityStatus');
        $this->actingAs($this->admin)->put('/helper/' . $user->id, ['activityStatus' => 'green',
            'helperOriginType' => 'internal', 'helperOriginName' => 'OG "Süd"'])->assertSessionHasErrors('helperOriginName');
        $this->actingAs($this->admin)->post('/helper/status', ['activityStatus' => 'red', 'user_ids' => [$user->id]])
            ->assertSessionHasErrors('reason');

        $this->assertSame('green', Client_user::where('user_id', $user->id)->first()->activityStatus);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_BulkStatusChange()
    {
        $a = $this->createHelper('A', 'green');
        $b = $this->createHelper('B', 'red');
        $c = $this->createHelper('C', 'green');
        $this->assign($a, $this->otherClient, 'green');

        $this->actingAs($this->admin)->post('/helper/status',
            ['user_ids' => [$a->id, $b->id], 'activityStatus' => 'red', 'reason' => 'Saisonende'])->assertRedirect('/user');

        $status = Client_user::where('client_id', $this->client->id)->pluck('activityStatus', 'user_id');
        $this->assertSame(['red', 'red', 'green'], [$status[$a->id], $status[$b->id], $status[$c->id]]);
        //nur in der aktuellen Gliederung, Log nur bei tatsächlicher Änderung
        $this->assertSame('green', $a->clientUserOf($this->otherClient->id)->activityStatus);
        $this->assertSame([$a->id], ActivityLog::pluck('subject_id')->all());
    }

    public function test_UsersOfOtherClientsCannotBeChanged()
    {
        $own = $this->createHelper('A', 'green');
        $foreign = User::factory()->create();
        $this->assign($foreign, $this->otherClient, 'green');

        $this->actingAs($this->admin)->put('/helper/' . $foreign->id, ['activityStatus' => 'red', 'reason' => 'x',
            'helperOriginType' => 'internal', 'helperOriginName' => 'OG A'])->assertStatus(402);
        $this->actingAs($this->admin)->post('/helper/status', ['user_ids' => [$own->id, $foreign->id],
            'activityStatus' => 'red', 'reason' => 'x'])->assertStatus(402);

        $this->assertSame(2, Client_user::where('activityStatus', 'green')->count());
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_NonAdminHasNoAccess()
    {
        $user = $this->createHelper('A', 'green', ['isStatisticEditor' => true]);

        $this->actingAs($user)->get('/helper')->assertStatus(402);
        $this->actingAs($user)->post('/helper/export', [])->assertStatus(402);
        $this->actingAs($user)->put('/helper/' . $user->id, ['activityStatus' => 'red'])->assertStatus(402);
        $this->actingAs($user)->post('/helper/status', ['user_ids' => [$user->id]])->assertStatus(402);
    }

    public function test_SuperadminUserListWorksWithoutMembership()
    {
        $foreign = User::factory()->create(['name' => 'Fremd']);
        $this->assign($foreign, $this->otherClient, 'green');
        $this->admin->role = 'admin';
        $this->admin->save();

        $this->actingAs($this->admin)->get('/superadmin/user')->assertStatus(200)->assertSee('Fremd')->assertDontSee('statusModal');
        $this->actingAs($this->admin)->get('/user/' . $foreign->id . '/edit')->assertStatus(200)->assertDontSee('id="activity-logs"', false);
        $this->actingAs($this->admin)->get('/user')->assertStatus(200)->assertSee('statusModal');
    }

    public function test_MenuLinksToUserListOfClient()
    {
        $this->actingAs($this->admin)->get('/user')->assertStatus(200)->assertSee('href="' . url('/user') . '"', false);
    }

    public function test_DemoDataCoversAllStatuses()
    {
        $this->admin->delete();
        $this->client->delete();
        $this->otherClient->delete();
        $this->artisan('demo:createDemoClient')->assertExitCode(0);
        //zweiter Lauf = nächtlicher Reset
        $this->artisan('demo:createDemoClient')->assertExitCode(0);

        $admin = User::where('email', 'admin.demodienstplan@philhil.de')->first();
        $response = $this->actingAs($admin)->get('/helper')->assertStatus(200);
        $this->assertEquals(['green' => 6, 'yellow' => 3, 'red' => 2], $response->viewData('status_counts'));
        $this->assertEquals(['internal' => 4, 'external' => 3, 'unknown' => 2], $response->viewData('origin_type_counts'));

        //Der letzte Eintrag des Änderungsprotokolls passt zum aktuellen Status
        $logs = ActivityLog::orderBy('created_at')->get();
        $this->assertCount(7, $logs); //der Reset löscht die alten Einträge
        foreach ($logs->keyBy('subject_id') as $log) {
            $this->assertSame($log->changes['activityStatus']['new'], Client_user::where('user_id', $log->subject_id)->first()->statusLabel());
        }
    }

    public function test_MigrationsCanBeRolledBack()
    {
        $path = 'database/migrations/';
        $files = [$path . '2026_12_26_100000_add_helperstatus_to_client_user_table.php', $path . '2026_12_26_100100_create_activity_logs_table.php'];

        $this->artisan('migrate:rollback', ['--path' => $files, '--force' => true])->assertExitCode(0);
        $this->assertFalse(\Schema::hasColumn('client_user', 'activityStatus'));
        $this->assertFalse(\Schema::hasTable('activity_logs'));
        $this->artisan('migrate', ['--path' => $files, '--force' => true])->assertExitCode(0);
        $this->assertTrue(\Schema::hasColumn('client_user', 'activityStatus'));
    }
}
