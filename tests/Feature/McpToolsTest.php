<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Mcp\DienstplanServer;
use App\Mcp\Tools\AddPositions;
use App\Mcp\Tools\CopyService;
use App\Mcp\Tools\CreateService;
use App\Mcp\Tools\GetService;
use App\Mcp\Tools\ListQualifications;
use App\Mcp\Tools\ListServices;
use App\Position;
use App\Qualification;
use App\Service;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\EnablesMcp;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class McpToolsTest extends TestCase
{
    use RefreshDatabase, UsesClients, EnablesMcp;

    private function makeQualification(Client $client, $name, $required = false)
    {
        $qualification = new Qualification(['name' => $name, 'short' => $name, 'isservicedefault' => false, 'defaultcount' => 1, 'defaultrequiredasposition' => $required]);
        $qualification->client_id = $client->id;
        $qualification->save();

        return $qualification;
    }

    private function makeService(Client $client, $date, array $attributes = [])
    {
        $service = new Service($attributes + ['date' => Carbon::parse($date), 'comment' => 'Dienst ' . $client->name]);
        $service->client_id = $client->id;
        $service->save();

        return $service;
    }

    private function makePosition(Service $service, Qualification $qualification, ?User $user = null, $comment = null)
    {
        $position = new Position(['service_id' => $service->id, 'qualification_id' => $qualification->id, 'requiredposition' => 1, 'service_focal' => $user ? 1 : 0]);
        $position->user_id = $user?->id;
        $position->comment = $comment;
        $position->save();

        return $position;
    }

    /** @return array the answer of the tool */
    private function ask(User $user, $tool, array $arguments = [])
    {
        $answer = null;
        DienstplanServer::actingAs($user, 'api')->tool($tool, $arguments)->assertHasNoErrors()
            ->assertStructuredContent(function ($json) use (&$answer) {
                $answer = $json->etc()->toArray();
            });

        return $answer;
    }

    private function assertFails(User $user, $tool, array $arguments, $message)
    {
        DienstplanServer::actingAs($user, 'api')->tool($tool, $arguments)->assertHasErrors([$message]);
    }

    private function tomorrow($time = '10:00')
    {
        return Carbon::tomorrow()->format('Y-m-d ') . $time;
    }

    public function test_list_qualifications_only_of_the_current_client()
    {
        $a = $this->makeClient('A');
        $qualification = $this->makeQualification($a, 'Bootsführer', true);
        $this->makeQualification($this->makeClient('B'), 'Fremd');

        $this->assertSame([
            'client' => 'A',
            'qualifications' => [['id' => $qualification->id, 'name' => 'Bootsführer', 'short' => 'Bootsführer', 'required_by_default' => true]],
        ], $this->ask($this->makeMember($a, true), ListQualifications::class));
    }

    public function test_list_services_by_period_and_page()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a, 'Q');
        $past = $this->makeService($a, '-1 year');
        $today = $this->makeService($a, 'today 00:00');
        $next = $this->makeService($a, '+3 days');
        $this->makePosition($next, $qualification, $admin);
        $this->makePosition($next, $qualification);
        $this->makeService($this->makeClient('B'), '+1 day');

        $answer = $this->ask($admin, ListServices::class);
        $this->assertSame([$today->id, $next->id], array_column($answer['services'], 'id'));
        $this->assertSame(['positions' => 2, 'free_positions' => 1, 'free_required_positions' => 1],
            array_intersect_key($answer['services'][1], ['positions' => 1, 'free_positions' => 1, 'free_required_positions' => 1]));
        $this->assertSame(route('service.edit', $next->id), $answer['services'][1]['link']);

        $answer = $this->ask($admin, ListServices::class, ['page' => 2, 'per_page' => 1]);
        $this->assertSame([$next->id], array_column($answer['services'], 'id'));
        $this->assertSame([2, 2, 2], [$answer['page'], $answer['pages'], $answer['total']]);

        $this->assertSame([$past->id], array_column($this->ask($admin, ListServices::class, ['period' => 'past'])['services'], 'id'));
        $this->assertFails($admin, ListServices::class, ['per_page' => 51], 'per page');
    }

    public function test_get_service_shows_no_personal_data()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $helper = $this->makeMember($a, false, ['name' => 'Geheimname', 'first_name' => 'Vornamegeheim', 'email' => 'geheim@example.com', 'mobilenumber' => '0170999']);
        $qualification = $this->makeQualification($a, 'Q');
        $service = $this->makeService($a, '+1 day', ['location' => 'See']);
        $this->makePosition($service, $qualification, $helper, 'Turm 1');
        $this->makePosition($service, $qualification);

        $answer = $this->ask($admin, GetService::class, ['service_id' => $service->id]);
        $this->assertSame(['occupied', 'free'], array_column($answer['positions'], 'status'));
        $this->assertSame(['Turm 1', null], array_column($answer['positions'], 'comment'));
        $this->assertSame(['qualification_id', 'qualification', 'required', 'comment', 'status'], array_keys($answer['positions'][0]));

        $all = json_encode([$answer, $this->ask($admin, ListServices::class),
            $this->ask($admin, CopyService::class, ['service_id' => $service->id, 'date' => $this->tomorrow()])]);
        foreach (['Geheimname', 'Vornamegeheim', 'geheim@example.com', '0170999', 'user_id', 'service_focal'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_create_service()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $swimmer = $this->makeQualification($a, 'Schwimmer');
        $driver = $this->makeQualification($a, 'Bootsführer', true);
        $arguments = [
            'date' => $this->tomorrow('09:00'), 'end' => $this->tomorrow('18:00'), 'location' => 'See', 'comment' => 'Seefest', 'hastoauthorize' => false,
            'positions' => [
                ['qualification_id' => $swimmer->id, 'count' => 30, 'comment' => 'Strand'],
                ['qualification_id' => $driver->id],
                ['qualification_id' => $driver->id, 'required' => false],
            ],
        ];

        //preview, nothing is written
        $preview = $this->ask($admin, CreateService::class, $arguments + ['dry_run' => true]);
        $this->assertSame([0, 0], [Service::count(), Position::count()]);
        $this->assertSame(32, $preview['positions_total']);
        $this->assertSame([
            ['qualification_id' => $swimmer->id, 'qualification' => 'Schwimmer', 'count' => 30, 'required' => false, 'comment' => 'Strand'],
            ['qualification_id' => $driver->id, 'qualification' => 'Bootsführer', 'count' => 1, 'required' => true, 'comment' => null],
            ['qualification_id' => $driver->id, 'qualification' => 'Bootsführer', 'count' => 1, 'required' => false, 'comment' => null],
        ], $preview['positions']);

        $answer = $this->ask($admin, CreateService::class, $arguments);
        $service = Service::sole();
        $this->assertSame($a->id, $service->client_id);
        $this->assertSame([$this->tomorrow('09:00:00'), $this->tomorrow('18:00:00')], [(string) $service->date, (string) $service->dateEnd]);
        $this->assertSame(['See', 'Seefest', 0], [$service->location, $service->comment, (int) $service->hastoauthorize]);
        $this->assertSame(32, $service->openpositions()->count());
        $this->assertSame(1, $service->openpositions_required()->count());
        $this->assertSame(route('service.edit', $service->id), $answer['service']['link']);
        $this->assertSame($preview['positions'], $answer['positions']);
        Mail::assertNothingOutgoing();

        $this->actingAs($admin, 'web')->get($answer['service']['link'])->assertOk();
    }

    public function test_create_service_with_wrong_data_writes_nothing()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $own = $this->makeQualification($a, 'Schwimmer');
        $foreign = $this->makeQualification($this->makeClient('B'), 'Fremd');
        $positions = [['qualification_id' => $own->id]];

        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => [...$positions, ['qualification_id' => $foreign->id]]],
            'Unknown qualification id: ' . $foreign->id . '. Nothing was created. Valid ids: ' . $own->id . ' = Schwimmer.');
        $this->assertFails($admin, CreateService::class, ['date' => Carbon::yesterday()->format('Y-m-d 10:00'), 'positions' => $positions], 'date');
        $this->assertFails($admin, CreateService::class, ['date' => '12.07.2099', 'positions' => $positions], 'date');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow('10:00'), 'end' => $this->tomorrow('09:00'), 'positions' => $positions], 'end');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => []], 'positions');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => 'x'], 'positions');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => [1]]]], 'positions');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => $positions, 'dry_run' => 'true'], 'dry run');
        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => $own->id, 'comment' => str_repeat('x', 191)]]], 'comment');
        $this->assertSame([0, 0], [Service::count(), Position::count()]);
    }

    public function test_limit_of_positions()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $id = $this->makeQualification($a, 'Q')->id;
        $service = $this->makeService($a, '+1 day');
        $tooMany = [['qualification_id' => $id, 'count' => 150], ['qualification_id' => $id, 'count' => 51]];

        $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow(), 'positions' => $tooMany], 'These are 201 positions, at most 200');
        $this->assertFails($admin, AddPositions::class, ['service_id' => $service->id, 'positions' => $tooMany], 'These are 201 positions, at most 200');
        $this->assertSame(0, Position::count());

        $this->ask($admin, AddPositions::class, ['service_id' => $service->id, 'positions' => [['qualification_id' => $id, 'count' => 200]]]);
        $this->assertSame(200, $service->positions()->count());

        $this->makePosition($service, Qualification::first());
        $this->assertFails($admin, CopyService::class, ['service_id' => $service->id, 'date' => $this->tomorrow()], 'The service has 201 positions, at most 200');
        $this->assertSame(1, Service::count());
    }

    public function test_limit_of_positions_of_a_service()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $id = $this->makeQualification($a, 'Q')->id;
        $service = $this->makeService($a, '+1 day');
        $add = fn ($count) => ['service_id' => $service->id, 'positions' => [['qualification_id' => $id, 'count' => $count]]];

        $this->ask($admin, AddPositions::class, $add(200));
        $this->ask($admin, AddPositions::class, $add(200));
        $this->assertFails($admin, AddPositions::class, $add(101), 'The service already has 400 positions, at most 500');
        $this->assertSame(400, $service->positions()->count());
        $this->assertSame(500, $this->ask($admin, AddPositions::class, $add(100))['positions_total']);
    }

    public function test_limits_of_dates()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a, 'Q');
        $long = $this->makeService($a, '2020-01-01 10:00', ['dateEnd' => Carbon::parse('2020-03-01 10:00')]);
        $this->makePosition($long, $qualification);
        $positions = ['positions' => [['qualification_id' => $qualification->id]]];
        $format = fn ($date) => $date->format('Y-m-d H:i');

        foreach ([true, false] as $dryRun) {
            $late = ['date' => $format(now()->addYears(3)->addDay()), 'dry_run' => $dryRun];
            $this->assertFails($admin, CreateService::class, $late + $positions, 'more than 3 years ahead');
            $this->assertFails($admin, CopyService::class, $late + ['service_id' => $long->id], 'more than 3 years ahead');
            $this->assertFails($admin, CreateService::class, ['date' => $this->tomorrow('10:00'), 'end' => $format(Carbon::parse('tomorrow 10:01')->addDays(31)), 'dry_run' => $dryRun] + $positions, 'longer than 31 days');
            $this->assertFails($admin, CopyService::class, ['date' => $this->tomorrow(), 'service_id' => $long->id, 'dry_run' => $dryRun], 'longer than 31 days');
        }
        $this->assertSame(1, Service::count());

        $this->ask($admin, CreateService::class, ['date' => $format(now()->addYears(3)->subDay()), 'end' => $format(now()->addYears(3)->addDays(29))] + $positions);
        $this->assertSame(2, Service::count());
    }

    public function test_an_error_while_writing_leaves_nothing_behind()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $id = $this->makeQualification($a, 'Q')->id;
        $count = 0;
        Position::creating(function () use (&$count) {
            if (++$count == 3) {
                throw new \RuntimeException('broken');
            }
        });

        try {
            DienstplanServer::actingAs($admin, 'api')->tool(CreateService::class, ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => $id, 'count' => 5]]])
                ->assertHasErrors();
        } finally {
            Position::flushEventListeners();
        }
        $this->assertSame([3, 0, 0], [$count, Service::count(), Position::count()]);
    }

    public function test_copy_service()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a, 'Q');
        $source = $this->makeService($a, '2020-07-11 20:00', ['dateEnd' => Carbon::parse('2020-07-12 02:30'), 'location' => 'See', 'comment' => "Seefest\nabends", 'hastoauthorize' => 0]);
        $this->makePosition($source, $qualification, $admin, 'Turm');
        $this->makePosition($source, $qualification);

        $arguments = ['service_id' => $source->id, 'date' => $this->tomorrow('21:00')];
        $preview = $this->ask($admin, CopyService::class, $arguments + ['dry_run' => true]);
        $this->assertSame([1, 2], [Service::count(), Position::count()]);
        $this->assertSame(2, $preview['positions_total']);

        $answer = $this->ask($admin, CopyService::class, $arguments);
        $copy = Service::findOrFail($answer['service']['id']);
        $this->assertSame([$this->tomorrow('21:00:00'), Carbon::parse('tomorrow')->addDay()->format('Y-m-d 03:30:00')], [(string) $copy->date, (string) $copy->dateEnd]);
        $this->assertSame(['See', 'Seefest abends', 0], [$copy->location, $copy->comment, (int) $copy->hastoauthorize]);
        $this->assertSame(['Turm', null], $copy->positions()->orderBy('id')->pluck('comment')->all());
        $this->assertSame([null, null], $copy->positions()->pluck('user_id')->all());
        $this->assertSame(0, (int) $copy->positions()->sum('service_focal'));
        $this->assertSame(1, $source->assignpositions()->count());
        Mail::assertNothingOutgoing();

        $answer = $this->ask($admin, CopyService::class, $arguments + ['end' => $this->tomorrow('22:00'), 'dry_run' => true]);
        $this->assertSame($this->tomorrow('22:00'), $answer['service']['end']);
        $this->assertFails($admin, CopyService::class, ['service_id' => $source->id, 'date' => '2020-07-11 20:00'], 'date');
    }

    public function test_add_positions_only_to_a_future_service()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a, 'Q');
        $service = $this->makeService($a, '+1 day');
        $this->makePosition($service, $qualification, $admin);
        $positions = [['qualification_id' => $qualification->id, 'count' => 2, 'required' => true]];

        $answer = $this->ask($admin, AddPositions::class, ['service_id' => $service->id, 'positions' => $positions]);
        $this->assertSame([2, 3], [$answer['added_total'], $answer['positions_total']]);
        $this->assertSame(route('service.edit', $service->id), $answer['service']['link']);
        $this->assertSame([1, 2], [$service->assignpositions()->count(), $service->openpositions()->count()]);

        $past = $this->makeService($a, '-1 day');
        $this->assertFails($admin, AddPositions::class, ['service_id' => $past->id, 'positions' => $positions], 'in the past');
        $this->assertSame(0, $past->positions()->count());
    }

    public function test_services_of_other_clients_do_not_exist()
    {
        $a = $this->makeClient('A');
        $b = $this->makeClient('B');
        $admin = $this->makeMember($a, true);
        $foreign = $this->makeService($b, '+1 day');
        $this->makePosition($foreign, $this->makeQualification($b, 'Fremd'));
        $positions = [['qualification_id' => $this->makeQualification($a, 'Q')->id]];

        $message = 'There is no service with the id ' . $foreign->id;
        $this->assertFails($admin, GetService::class, ['service_id' => $foreign->id], $message);
        $this->assertFails($admin, CopyService::class, ['service_id' => $foreign->id, 'date' => $this->tomorrow()], $message);
        $this->assertFails($admin, AddPositions::class, ['service_id' => $foreign->id, 'positions' => $positions], $message);
        $this->assertSame([1, 1], [Service::count(), Position::count()]);
    }

    public function test_rights_are_checked_at_every_call()
    {
        $a = $this->makeClient('A');
        $b = $this->makeClient('B');
        $qualification = $this->makeQualification($a, 'Q');
        $service = $this->makeService($a, '+1 day');
        $positions = [['qualification_id' => $qualification->id]];
        $tools = [
            ListQualifications::class => [], ListServices::class => [], GetService::class => ['service_id' => $service->id],
            CreateService::class => ['date' => $this->tomorrow(), 'positions' => $positions],
            CopyService::class => ['service_id' => $service->id, 'date' => $this->tomorrow()],
            AddPositions::class => ['service_id' => $service->id, 'positions' => $positions],
        ];
        $denied = function (User $user) use ($tools) {
            foreach ($tools as $tool => $arguments) {
                $this->assertFails($user->fresh(), $tool, $arguments, 'Not allowed');
            }
            $this->assertSame([1, 0], [Service::count(), Position::count()]);
        };

        $denied($this->makeMember($a));                                                //no admin
        $denied($this->makeMember($a, false, ['role' => 'admin']));                    //superadmin has the same rights as in the web form
        $denied($this->makeMember($a, true, ['approved' => 0]));                       //account not approved
        $denied($this->makeMember($b, true, ['currentclient_id' => $a->id]));          //admin of another client

        $admin = $this->makeMember($a, true);
        $this->ask($admin, ListServices::class);
        $membership = Client_user::where('user_id', $admin->id);
        $membership->update(['approved' => false]);
        $denied($admin);
        $membership->update(['approved' => true, 'isAdmin' => false]);
        $denied($admin);
        $membership->update(['isAdmin' => true]);
        $this->ask($admin->fresh(), ListServices::class);
        $membership->delete();
        $denied($admin);
    }

    public function test_only_plain_text_is_stored()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $id = $this->makeQualification($a, 'Q')->id;

        $this->ask($admin, CreateService::class, [
            'date' => $this->tomorrow(), 'location' => "See\\", 'comment' => "Fest <script>alert(1)</script>\n<scr<b>ipt> für <18 & 'alle'",
            'positions' => [['qualification_id' => $id, 'comment' => '<img src=x onerror=alert(1)>Turm "1"'], ['qualification_id' => $id, 'comment' => '<b></b> ']],
        ]);

        $service = Service::sole();
        $this->assertSame("Fest alert(1) ipt› für ‹18 & 'alle'", $service->comment);
        $this->assertSame('See/', $service->location);
        $this->assertSame(['Turm "1"', null], $service->positions()->orderBy('id')->pluck('comment')->all());

        //also if old data contains tags, the pages print them escaped
        $service->update(['comment' => '</textarea><script>evil()</script>']);
        Position::query()->update(['comment' => '<script>evil()</script>']);
        foreach (['/service', '/calendar', '/service/' . $service->id . '/edit'] as $url) {
            $this->actingAs($admin, 'web')->get($url)->assertOk()->assertDontSee('<script>evil()', false)->assertSee('evil()');
        }
    }
}
