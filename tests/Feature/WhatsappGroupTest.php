<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Qualification;
use App\Qualification_user;
use App\User;
use App\WhatsappGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WhatsappGroupTest extends TestCase
{
    use RefreshDatabase;

    private $client;
    private $otherClient;
    private $admin;
    private $group;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('config:clear');
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->client = $this->createClient('Bezirk');
        $this->otherClient = $this->createClient('Andere');
        //Admin ist rot, damit er in keinem Ergebnis auftaucht
        $this->admin = $this->createPerson('Admin', null, ['isAdmin' => true, 'activityStatus' => 'red'])->user;
        $this->group = $this->client->whatsappGroups()->create(['name' => 'Wache 1']);
    }

    private function createClient($name)
    {
        return Client::create([
            'name' => $name, 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => false, 'mailSenderName' => 'Test', 'mailReplyAddress' => 'test@example.com',
            'module_training' => true, 'module_training_credit' => false, 'module_statistic' => true, 'module_survey' => true,
        ]);
    }

    private function createPerson($name, $number, $attributes = [], $client = null)
    {
        $client = $client ?? $this->client;
        $user = User::factory()->create(['name' => $name, 'first_name' => 'Vor' . $name, 'mobilenumber' => $number,
            'currentclient_id' => $client->id]);
        $person = new Client_user(['client_id' => $client->id, 'user_id' => $user->id]);
        $person->forceFill($attributes + ['approved' => true, 'activityStatus' => 'green'])->save();
        return $person;
    }

    private function createQualification($short, $client)
    {
        $qualification = new Qualification(['name' => $short . ' lang', 'short' => $short, 'isservicedefault' => false,
            'defaultcount' => 0, 'defaultrequiredasposition' => false]);
        $qualification->client_id = $client->id;
        $qualification->save();
        return $qualification;
    }

    private function url($suffix = '')
    {
        return '/whatsappgroup/' . $this->group->id . $suffix;
    }

    private function upload($content)
    {
        return $this->actingAs($this->admin)->from($this->url())
            ->post($this->url('/check'), ['participants' => UploadedFile::fake()->createWithContent('wache.csv', $content)]);
    }

    private function check($rows)
    {
        return $this->upload("\xEF\xBB\xBFnummer;name\r\n" . implode("\r\n", $rows))
            ->assertStatus(200)->assertViewIs('whatsappgroup.check')->viewData('check');
    }

    //['Name' => 'Grund']
    private function reasons($rows)
    {
        return array_column($rows, 'reason', 'name');
    }

    public function test_AssignedModeFindsRemovalsAndAdditions()
    {
        $persons = [
            $this->createPerson('Ok', '0151 1111111'),
            $this->createPerson('Gelb', '49 151 2222222', ['activityStatus' => 'yellow']),
            $this->createPerson('Rot', '+49 151 3333333', ['activityStatus' => 'red']),
            $this->createPerson('Fehlt', '+49 (0)151 4444444'),
        ];
        $this->group->members()->attach(array_column($persons, 'id'));
        $this->createPerson('Fremd', '0151 5555555');
        $this->createPerson('Offen', '0151 6666666', ['approved' => false]);
        $this->createPerson('Woanders', '0151 7777777', [], $this->otherClient);
        $this->group->update(['exceptions' => "0151 8888888;Hausmeister\r\n"]);

        $check = $this->check(['"+491511111111";"x"', '"+491512222222";""', '"+491513333333";""', '"+491515555555";""',
            '"+491516666666";""', '"+491517777777";"Unbekannter"', '"+491518888888";""', '"+491511111111";"doppelt"']);

        $this->assertSame([
            'Rot, VorRot' => 'Status "nicht aktiv"', 'Fremd, VorFremd' => 'nicht zugeordnet', 'Offen, VorOffen' => 'nicht freigegeben',
            'Unbekannter' => 'Nummer in dieser Gliederung unbekannt',
        ], $this->reasons($check->remove));
        $this->assertSame([['name' => 'Fehlt, VorFehlt', 'number' => '+491514444444', 'reason' => '']], $check->add);
        $this->assertSame([], $check->review);
        $this->assertSame([2, 1], [$check->ok, $check->exceptions]);

        $this->group->update(['allow_yellow' => false]);
        $check = $this->check(['"+491512222222";""']);
        $this->assertSame(['Gelb, VorGelb' => 'Status "gelegentlich aktiv" ist in dieser Gruppe nicht erlaubt'], $this->reasons($check->remove));
        $this->assertSame(['Fehlt, VorFehlt', 'Ok, VorOk'], array_column($check->add, 'name'));
    }

    public function test_RuleModeUsesQualifications()
    {
        $rs = $this->createQualification('RS', $this->client);
        $with = $this->createPerson('Mit', '0151 1111111');
        $this->createPerson('Ohne', '0151 2222222');
        Qualification_user::create(['qualification_id' => $rs->id, 'user_id' => $with->user_id]);
        $this->group->update(['mode' => 'rule']);

        $check = $this->check(['"+491512222222";""']);
        $this->assertSame([[], ['Mit, VorMit']], [$check->remove, array_column($check->add, 'name')]);

        $this->group->qualifications()->attach($rs->id);
        $check = $this->check(['"+491512222222";""']);
        $this->assertSame(['Ohne, VorOhne' => 'Qualifikation fehlt'], $this->reasons($check->remove));
        $this->assertSame(['Mit, VorMit'], array_column($check->add, 'name'));
    }

    public function test_UnclearCasesNeedReview()
    {
        $this->group->update(['mode' => 'rule']);
        $this->createPerson('Ohnenummer', null);
        $this->createPerson('Neuenummer', '0151 1111111');
        $this->createPerson('Eltern', '0151 2222222');
        $this->createPerson('Kind', '0151 2222222', ['activityStatus' => 'red']);

        $check = $this->check(['"";"Versteckt"', '"+491519999999";"vorneuenummer NEUENUMMER"', '"+491512222222";""']);
        $this->assertSame([], $check->remove);
        $this->assertSame([], $check->add);
        $this->assertSame(['Versteckt', 'vorneuenummer NEUENUMMER', 'Eltern, VorEltern / Kind, VorKind', 'Ohnenummer, VorOhnenummer'],
            array_column($check->review, 'name'));
    }

    public function test_GuideContainsExportScript()
    {
        $script = file_get_contents(resource_path('assets/js/whatsapp-gruppe-exportieren.js'));

        //assertSee escaped wie Blade, das Skript muss vollständig und unverändert auf der Seite stehen
        $this->actingAs($this->admin)->get($this->url())->assertStatus(200)
            ->assertSee('So geht der Abgleich')->assertSee($script);
    }

    public function test_InvalidFilesAreRejected()
    {
        foreach (['', 'irgendwas', "nummer,name\n+49151,A", 'nummer;name', "nummer;name\n4,91511E+12;A"] as $content) {
            $this->upload($content)->assertRedirect($this->url())->assertSessionHasErrors('participants');
        }
        $this->actingAs($this->admin)->post($this->url('/check'))->assertSessionHasErrors('participants');
        $this->assertNull($this->group->fresh()->last_checked_at);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_CheckIsLoggedWithoutPersonalData()
    {
        $this->upload("nummer;name\n+491511111111;M\xFCller <b>")->assertStatus(200)
            ->assertSee('wache.csv')->assertSee('Müller &lt;b&gt;', false)->assertSee('+491511111111');

        $log = ActivityLog::sole();
        $this->assertSame(['whatsappgroup.check', ['Ergebnis: Wache 1: 1 Teilnehmer, 1 raus, 0 rein, 0 zu prüfen'], 'client', $this->admin->id],
            [$log->action, $log->changeLines(), $log->subject_type, $log->actor_id]);
        $this->assertSame($this->admin->id, $this->group->fresh()->last_checked_by);
        $this->actingAs($this->admin)->get('/whatsappgroup')->assertDontSee('noch nie');
    }

    public function test_GroupCanBeConfigured()
    {
        $rs = $this->createQualification('RS', $this->client);
        $foreign = $this->createQualification('XX', $this->otherClient);
        $data = ['name' => 'Wache 2', 'mode' => 'rule', 'allow_yellow' => 0, 'qualification_ids' => [$rs->id], 'exceptions' => '0151 1234567;Notiz'];

        $this->actingAs($this->admin)->post('/whatsappgroup', $data)->assertSessionHasNoErrors()->assertRedirect();
        $group = WhatsappGroup::where('name', 'Wache 2')->firstOrFail();
        $this->assertSame([$this->client->id, 'rule', false], [$group->client_id, $group->mode, $group->allow_yellow]);
        $this->assertSame([$rs->id], $group->qualifications()->pluck('qualifications.id')->all());
        $this->actingAs($this->admin)->get('/whatsappgroup')->assertSee('Qualifikation RS lang');

        $invalid = ['name' => 'Wache 1', 'mode' => 'x', 'qualification_ids' => [$foreign->id], 'exceptions' => 'Hausmeister'] + $data;
        $this->actingAs($this->admin)->put('/whatsappgroup/' . $group->id, $invalid)
            ->assertSessionHasErrors(['name', 'mode', 'qualification_ids.0', 'exceptions']);

        $this->actingAs($this->admin)->put('/whatsappgroup/' . $group->id, ['name' => 'Wache 2', 'mode' => 'assigned', 'allow_yellow' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $group->qualifications()->count());

        $this->actingAs($this->admin)->delete('/whatsappgroup/' . $group->id)->assertRedirect('/whatsappgroup');
        $this->assertSame(['Wache 1'], WhatsappGroup::pluck('name')->all());
    }

    public function test_MembersAreAssignedAndLogged()
    {
        $a = $this->createPerson('A', '0151 1111111');
        $red = $this->createPerson('Rot', '0151 2222222', ['activityStatus' => 'red']);
        $foreign = $this->createPerson('Fremd', '0151 3333333', [], $this->otherClient);

        $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$a->id]])->assertRedirect($this->url());
        foreach ([$red, $foreign] as $person) {
            $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$person->id]])->assertStatus(402);
        }
        $this->assertSame([$a->id], $this->group->members()->pluck('client_user.id')->all());
        $this->actingAs($this->admin)->get('/user/' . $a->user_id . '/edit')->assertSee('WhatsApp-Gruppe: Wache 1');
        $this->actingAs($this->admin)->delete($this->url('/members'), ['member_ids' => [$a->id]])->assertRedirect($this->url());
        $this->assertSame(2, ActivityLog::whereIn('action', ['whatsappgroup.assigned', 'whatsappgroup.removed'])->aboutUser($a->user_id)->count());

        //wie in ClientController@removeuser
        $this->group->members()->attach($a->id);
        Client_user::where('id', $a->id)->forceDelete();
        $this->assertSame(0, DB::table('whatsapp_group_client_user')->count());
    }

    public function test_OnlyAdminsOfTheClientHaveAccess()
    {
        $user = $this->createPerson('User', '0151 1111111')->user;
        $foreignAdmin = $this->createPerson('Fremd', '0151 2222222', ['isAdmin' => true], $this->otherClient)->user;
        $file = ['participants' => UploadedFile::fake()->createWithContent('a.csv', "nummer;name\n+491511111111;A")];
        $data = ['name' => 'X', 'mode' => 'rule', 'allow_yellow' => 1];

        $this->actingAs($user)->get('/whatsappgroup')->assertStatus(402);
        $this->actingAs($user)->post('/whatsappgroup', $data)->assertStatus(402);
        $this->actingAs($foreignAdmin)->get('/whatsappgroup')->assertStatus(200)->assertDontSee('Wache 1');

        foreach ([$user, $foreignAdmin] as $person) {
            $this->actingAs($person)->get($this->url())->assertStatus(402);
            $this->actingAs($person)->get($this->url('/edit'))->assertStatus(402);
            $this->actingAs($person)->put($this->url(), $data)->assertStatus(402);
            $this->actingAs($person)->delete($this->url())->assertStatus(402);
            $this->actingAs($person)->post($this->url('/members'), ['member_ids' => [1]])->assertStatus(402);
            $this->actingAs($person)->delete($this->url('/members'), ['member_ids' => [1]])->assertStatus(402);
            $this->actingAs($person)->post($this->url('/check'), $file)->assertStatus(402);
        }
        $this->assertSame('Wache 1', $this->group->fresh()->name);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_MigrationCanBeRolledBack()
    {
        $path = ['--path' => 'database/migrations/2026_12_26_120000_create_whatsapp_groups_tables.php', '--force' => true];

        $this->artisan('migrate:rollback', $path)->assertExitCode(0);
        $this->assertFalse(\Schema::hasTable('whatsapp_groups'));
        $this->artisan('migrate', $path)->assertExitCode(0);
        $this->assertTrue(\Schema::hasTable('whatsapp_group_qualification'));
    }
}
