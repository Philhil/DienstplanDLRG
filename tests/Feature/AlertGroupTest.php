<?php

namespace Tests\Feature;

use App\ActivityLog;
use App\AlertGroup;
use App\Client;
use App\Client_user;
use App\Qualification;
use App\Qualification_user;
use App\User;
use App\WhatsappGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertGroupTest extends TestCase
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
        $this->admin = $this->createMember('Admin', $this->client, ['isAdmin' => true])->user;
        $this->group = $this->createGroup($this->client, 'SEG');
    }

    private function createClient($name)
    {
        return Client::create([
            'name' => $name, 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => false, 'mailSenderName' => 'Test', 'mailReplyAddress' => 'test@example.com',
            'module_training' => true, 'module_training_credit' => false, 'module_statistic' => true, 'module_survey' => true,
        ]);
    }

    private function createMember($name, $client, $attributes = [])
    {
        $user = User::factory()->create(['name' => $name, 'first_name' => 'Vor' . $name, 'currentclient_id' => $client->id]);
        $member = new Client_user(['client_id' => $client->id, 'user_id' => $user->id]);
        $member->forceFill($attributes + ['approved' => true])->save();
        return $member;
    }

    private function createGroup($client, $short_code, $attributes = [])
    {
        return $client->alertGroups()->create($attributes + ['short_code' => $short_code, 'name' => $short_code . ' lang']);
    }

    private function url($suffix = '')
    {
        return '/alertgroup/' . $this->group->id . $suffix;
    }

    private function memberIds()
    {
        return $this->group->members()->pluck('client_user.id')->sort()->values()->all();
    }

    public function test_AdminCanCreateRenameAndDeactivateGroup()
    {
        $this->actingAs($this->admin)->post('/alertgroup', ['short_code' => 'WRZ', 'name' => 'Wasserrettungszug', 'is_active' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $group = AlertGroup::where('short_code', 'WRZ')->firstOrFail();
        $this->assertSame($this->client->id, $group->client_id);

        $this->actingAs($this->admin)->put('/alertgroup/' . $group->id, ['short_code' => 'WRZ', 'name' => 'Neuer Name', 'is_active' => 0])
            ->assertSessionHasNoErrors()->assertRedirect('/alertgroup');
        $group->refresh();
        $this->assertSame('Neuer Name', $group->name);
        $this->assertFalse($group->is_active);
        $this->actingAs($this->admin)->get('/alertgroup')->assertStatus(200)->assertSee('Neuer Name')->assertSee('deaktiviert');
    }

    public function test_NameAndShortCodeAreUniquePerClient()
    {
        $this->createGroup($this->otherClient, 'BOOT');

        $this->actingAs($this->admin)->post('/alertgroup', ['short_code' => 'SEG', 'name' => 'SEG lang', 'is_active' => 1])
            ->assertSessionHasErrors(['short_code', 'name']);
        $this->actingAs($this->admin)->post('/alertgroup', ['is_active' => 1])->assertSessionHasErrors(['short_code', 'name']);
        $this->actingAs($this->admin)->post('/alertgroup', ['short_code' => 'BOOT', 'name' => 'BOOT lang', 'is_active' => 1])
            ->assertSessionHasNoErrors();
    }

    public function test_AddAndRemoveMembers()
    {
        $a = $this->createMember('A', $this->client);
        $b = $this->createMember('B', $this->client);

        $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$a->id]])->assertRedirect($this->url());
        //Erneutes Hinzufügen erzeugt keine doppelten Einträge und entfernt niemanden
        $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$a->id, $b->id]])->assertRedirect($this->url());
        $this->assertSame([$a->id, $b->id], $this->memberIds());

        $this->actingAs($this->admin)->delete($this->url('/members'), ['member_ids' => [$a->id]])->assertRedirect($this->url());
        $this->assertSame([$b->id], $this->memberIds());

        $this->actingAs($this->admin)->post($this->url('/members'))->assertSessionHasErrors('member_ids');
    }

    public function test_OnlyApprovedMembersOfOwnClientCanBeAdded()
    {
        $own = $this->createMember('Eigen', $this->client);
        $foreign = $this->createMember('Fremd', $this->otherClient);
        $pending = $this->createMember('Offen', $this->client, ['approved' => false]);

        $red = $this->createMember('Rot', $this->client, ['activityStatus' => 'red']);

        foreach ([$foreign, $pending, $red] as $member) {
            $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$own->id, $member->id]])->assertStatus(402);
        }
        $this->assertSame([], $this->memberIds());
    }

    public function test_GroupsOfOtherClientsAreNotAccessible()
    {
        $foreign = $this->createMember('Fremd', $this->otherClient);
        $own = $this->createMember('Eigen', $this->client);
        $this->group = $this->createGroup($this->otherClient, 'GEHEIM');
        $this->group->members()->attach($foreign->id);

        $this->actingAs($this->admin)->get('/alertgroup')->assertDontSee('GEHEIM');
        foreach (['', '/edit'] as $suffix) {
            $this->actingAs($this->admin)->get($this->url($suffix))->assertStatus(402);
        }
        $this->actingAs($this->admin)->post($this->url('/export'))->assertStatus(402);
        $this->actingAs($this->admin)->put($this->url(), ['short_code' => 'X', 'name' => 'X', 'is_active' => 1])->assertStatus(402);
        $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$own->id]])->assertStatus(402);
        $this->actingAs($this->admin)->delete($this->url('/members'), ['member_ids' => [$foreign->id]])->assertStatus(402);
        $this->assertSame([$foreign->id], $this->memberIds());
        $this->assertSame('GEHEIM', $this->group->fresh()->short_code);
    }

    public function test_NonAdminHasNoAccess()
    {
        $member = $this->createMember('User', $this->client);
        $user = $member->user;

        foreach (['/alertgroup', '/alertgroup/create', $this->url(), $this->url('/edit')] as $url) {
            $this->actingAs($user)->get($url)->assertStatus(402);
        }
        $this->actingAs($user)->post($this->url('/export'))->assertStatus(402);
        $this->actingAs($user)->post('/alertgroup', ['short_code' => 'X', 'name' => 'X', 'is_active' => 1])->assertStatus(402);
        $this->actingAs($user)->put($this->url(), ['short_code' => 'X', 'name' => 'X', 'is_active' => 1])->assertStatus(402);
        $this->actingAs($user)->post($this->url('/members'), ['member_ids' => [$member->id]])->assertStatus(402);
        $this->actingAs($user)->delete($this->url('/members'), ['member_ids' => [$member->id]])->assertStatus(402);
        $this->assertSame([], $this->memberIds());
        $this->assertSame(1, AlertGroup::count());
    }

    public function test_CandidatesCanBeFiltered()
    {
        $rs = new Qualification(['name' => 'Rettungsschwimmer', 'short' => 'RS', 'isservicedefault' => false,
            'defaultcount' => 0, 'defaultrequiredasposition' => false]);
        $rs->client_id = $this->client->id;
        $rs->save();
        $a = $this->createMember('Anton', $this->client);
        $b = $this->createMember('Berta', $this->client);
        $member = $this->createMember('Mitglied', $this->client);
        $this->createMember('Offen', $this->client, ['approved' => false]);
        $this->createMember('Fremd', $this->otherClient);
        $this->group->members()->attach($member->id);
        Qualification_user::create(['qualification_id' => $rs->id, 'user_id' => $a->user_id]);

        $candidates = function ($query) {
            return $this->actingAs($this->admin)->get($this->url($query))->assertStatus(200)
                ->viewData('candidates')->map(function ($candidate) {
                    return $candidate->user->name;
                })->all();
        };
        $this->assertSame(['Admin', 'Anton', 'Berta'], $candidates(''));
        $this->assertSame(['Anton'], $candidates('?qualification_id=' . $rs->id));
        $this->assertSame(['Berta'], $candidates('?search=VorBerta+Berta'));
        $this->assertSame([], $candidates('?search=%25'));
    }

    public function test_ExportContainsOnlyNamesOfApprovedMembers()
    {
        $this->group->update(['short_code' => 'SEG/1']);
        $formula = $this->createMember('=1+1', $this->client);
        $z = $this->createMember('Zett', $this->client);
        $oe = $this->createMember('Özil', $this->client);
        $pending = $this->createMember('Offen', $this->client, ['approved' => false]);
        $this->createMember('Ohne', $this->client);
        $this->group->members()->attach([$z->id, $oe->id, $formula->id, $pending->id]);

        $response = $this->actingAs($this->admin)->post($this->url('/export'))->assertStatus(200);
        $this->assertStringContainsString('alarmgruppe_seg1_', $response->headers->get('Content-Disposition'));
        $this->assertSame("\xEF\xBB\xBFnachname;vorname\n'=1+1;Vor=1+1\nÖzil;VorÖzil\nZett;VorZett\n", $response->streamedContent());
        $this->assertSame(3, $this->actingAs($this->admin)->get('/alertgroup')->viewData('alertgroups')->first()->green_count);

        $this->group->update(['is_active' => false]);
        $this->actingAs($this->admin)->post($this->url('/export'))->assertStatus(402);
    }

    public function test_RedMembersStayAssignedButAreNotExported()
    {
        $green = $this->createMember('Gruen', $this->client);
        $yellow = $this->createMember('Gelb', $this->client, ['activityStatus' => 'yellow']);
        $red = $this->createMember('Rot', $this->client, ['activityStatus' => 'red']);
        $this->group->members()->attach([$green->id, $yellow->id, $red->id]);

        $export = function ($parameters) {
            return $this->actingAs($this->admin)->post($this->url('/export'), $parameters);
        };
        $bom = "\xEF\xBB\xBF";
        $this->assertSame($bom . "nachname;vorname\nGruen;VorGruen\n", $export([])->streamedContent());
        $this->assertSame($bom . "nachname;vorname\nGelb;VorGelb\nGruen;VorGruen\n", $export(['include_yellow' => 1])->streamedContent());
        $this->assertSame(['Umfang: SEG, CSV nur aktiv, 1 Person(en)', 'Umfang: SEG, CSV aktiv + gelegentlich aktiv, 2 Person(en)'],
            ActivityLog::where(['action' => 'alertgroup.export', 'actor_id' => $this->admin->id])->orderBy('id')->get()->flatMap->changeLines()->all());
        //"Letzter Export" der Helferliste zeigt nur deren eigene Exporte
        $this->assertNull($this->actingAs($this->admin)->get('/helper')->assertStatus(200)->viewData('last_export'));

        $this->actingAs($this->admin)->get($this->url())->assertStatus(200)->assertSee('VorRot');
        $this->group->members()->detach([$green->id, $yellow->id]);
        $export(['include_yellow' => 1])->assertRedirect($this->url())->assertSessionHasErrors('export');
        $this->assertSame(2, ActivityLog::count());
    }

    public function test_AssignmentsAreLoggedOnce()
    {
        $a = $this->createMember('A', $this->client);
        $b = $this->createMember('B', $this->client);

        foreach ([1, 2] as $i) {
            $this->actingAs($this->admin)->post($this->url('/members'), ['member_ids' => [$a->id]]);
        }
        //B ist kein Mitglied und wird daher weder entfernt noch protokolliert
        foreach ([1, 2] as $i) {
            $this->actingAs($this->admin)->delete($this->url('/members'), ['member_ids' => [$a->id, $b->id]]);
        }
        $this->assertSame([['alertgroup.assigned', $a->user_id, ['Alarmgruppe: SEG']], ['alertgroup.removed', $a->user_id, ['Alarmgruppe: SEG → –']]],
            ActivityLog::ofClient($this->client->id)->orderBy('id')->get()->map(function ($log) {
                return [$log->action, $log->subject_id, $log->changeLines()];
            })->all());
        $this->actingAs($this->admin)->get('/user/' . $a->user_id . '/edit')->assertStatus(200)->assertSee('Alarmgruppe: SEG → –');
        $this->actingAs($this->admin)->get('/activitylog?action=alertgroup.assigned')->assertStatus(200)->assertSee('Alarmgruppe: SEG')->assertDontSee('SEG → –');
    }

    public function test_MembershipEndsWithRemovalFromClient()
    {
        $a = $this->createMember('A', $this->client);
        $this->group->members()->attach($a->id);

        //wie in ClientController@removeuser
        Client_user::where(['user_id' => $a->user_id, 'client_id' => $this->client->id])->forceDelete();
        $this->assertSame(0, DB::table('alert_group_client_user')->count());
    }

    public function test_DemoDataCanBeCreatedRepeatedly()
    {
        AlertGroup::query()->delete();
        User::query()->delete();
        Client::query()->delete();

        for ($i = 0; $i < 2; $i++) {
            $this->artisan('demo:createDemoClient');
            $this->assertSame(['EE' => 3, 'WRD' => 4, 'WRZ' => 4],
                AlertGroup::withCount('members')->orderBy('short_code')->pluck('members_count', 'short_code')->all());
            $this->assertSame(['Wache 1' => 4, 'Wache 2' => 4, 'Wache 3' => 0],
                WhatsappGroup::withCount('members')->orderBy('name')->pluck('members_count', 'name')->all());
            $this->assertSame(1, WhatsappGroup::where('name', 'Wache 3')->first()->qualifications()->count());
        }
    }

    public function test_MigrationCanBeRolledBack()
    {
        $path = ['--path' => 'database/migrations/2026_12_26_110000_create_alert_groups_tables.php', '--force' => true];

        $this->artisan('migrate:rollback', $path)->assertExitCode(0);
        $this->assertFalse(\Schema::hasTable('alert_groups'));
        $this->artisan('migrate', $path)->assertExitCode(0);
        $this->assertTrue(\Schema::hasTable('alert_group_client_user'));
    }
}
