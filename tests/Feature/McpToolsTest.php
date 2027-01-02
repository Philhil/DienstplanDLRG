<?php

namespace Tests\Feature;

use App\Actions\CreateTraining as CreateTrainingAction;
use App\ActivityLog;
use App\Calendar;
use App\Client;
use App\Client_user;
use App\Events\OnCreateNews;
use App\Jobs\PushCreated;
use App\Mail\NewsToMail;
use App\Mcp\DienstplanServer;
use App\Mcp\Tools\AddPositions;
use App\Mcp\Tools\ChangePositions;
use App\Mcp\Tools\CopyService;
use App\Mcp\Tools\CopyTraining;
use App\Mcp\Tools\CreateCalendarEntry;
use App\Mcp\Tools\CreateNews;
use App\Mcp\Tools\CreateService;
use App\Mcp\Tools\CreateTraining;
use App\Mcp\Tools\GetTraining;
use App\Mcp\Tools\ListOptions;
use App\Mcp\Tools\ListServices;
use App\Mcp\Tools\ListTrainings;
use App\News;
use App\Position;
use App\PositionCandidature;
use App\Qualification;
use App\Qualification_user;
use App\Service;
use App\Tag;
use App\Training;
use App\Training_user;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Feature\Concerns\EnablesMcp;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class McpToolsTest extends TestCase
{
    use RefreshDatabase, UsesClients, EnablesMcp;

    private function makeQualification(Client $client, $name = 'Q', $required = false)
    {
        $qualification = new Qualification(['name' => $name, 'short' => $name, 'isservicedefault' => false, 'defaultcount' => 1, 'defaultrequiredasposition' => $required]);
        $qualification->client_id = $client->id;
        $qualification->save();

        return $qualification;
    }

    private function makeTag(Client $client, $name, $internal = false)
    {
        $tag = new Tag(['name' => $name, 'color' => 'bg-red', 'sortorder' => 0, 'internal' => $internal]);
        $tag->client_id = $client->id;
        $tag->save();

        return $tag;
    }

    private function makeService(Client $client, $date, array $attributes = [])
    {
        $service = new Service($attributes + ['date' => Carbon::parse($date)]);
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

    /** A training with one position for 2.5 points. */
    private function makeTraining(Client $client, Qualification $qualification, array $attributes = [])
    {
        $client->forceFill(['module_training' => true])->save();
        $training = new Training($attributes + ['title' => 'Kurs', 'content' => '', 'date' => Carbon::parse('+1 day')]);
        $training->client_id = $client->id;
        $training->save();
        app(CreateTrainingAction::class)->addPositions($training, [['qualification_id' => $qualification->id, 'comment' => 'Praxis', 'points' => 2.5]]);

        return $training;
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

    /** The same after the user has agreed to the preview. */
    private function save(User $user, $tool, array $arguments)
    {
        return $this->ask($user, $tool, $arguments + ['dry_run' => false]);
    }

    private function assertFails(User $user, $tool, array $arguments, $message)
    {
        DienstplanServer::actingAs($user, 'api')->tool($tool, $arguments + ['dry_run' => false])->assertHasErrors([$message]);
    }

    private function tomorrow($time = '10:00')
    {
        return Carbon::tomorrow()->format('Y-m-d ') . $time;
    }

    /** Arguments for every tool of the server, a new tool has to be added here. */
    private function argumentsOfAllTools(Service $service, Qualification $qualification, ?Training $training = null)
    {
        $positions = [['qualification_id' => $qualification->id]];
        $id = ['service_id' => $service->id];

        return [
            'list_options' => [],
            'list_services' => [],
            'get_service' => $id,
            'create_service' => ['date' => $this->tomorrow(), 'positions' => $positions],
            'copy_service' => $id + ['date' => $this->tomorrow()],
            'add_positions' => $id + ['positions' => $positions],
            'change_positions' => $id + ['position_ids' => $service->positions()->pluck('id')->all(), 'required' => false],
            'list_trainings' => [],
            'get_training' => ['training_id' => $training?->id],
            'create_training' => ['title' => 'Kurs', 'date' => $this->tomorrow(), 'positions' => $positions],
            'copy_training' => ['training_id' => $training?->id, 'date' => $this->tomorrow()],
            'create_news' => ['title' => 'Neuigkeit', 'text' => 'Hallo', 'recipients' => 'everybody'],
            'create_calendar_entry' => ['title' => 'Grillen', 'date' => $this->tomorrow()],
        ];
    }

    private function postMcp($method, array $params = [])
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params])->assertOk();
    }

    public function test_no_tool_gives_data_of_users()
    {
        Mail::fake();
        config(['app.debug' => true]); //errors would be sent with their message
        $a = $this->makeClient('A');
        $person = fn ($name) => ['name' => $name . 'nachname', 'first_name' => $name . 'vorname', 'email' => strtolower($name) . '@geheim.example', 'mobilenumber' => '+49170' . crc32($name)];
        $admin = $this->makeMember($a, true, $person('Admin'));
        $helper = $this->makeMember($a, false, $person('Helfer') + ['id' => 987654321]);
        $applicant = $this->makeMember($a, false, $person('Bewerber') + ['id' => 987654322]);
        $qualification = $this->makeQualification($a);
        $service = $this->makeService($a, '+1 day', ['location' => 'Seebad', 'comment' => 'Sommerfest']);
        $service->finalized_by = $helper->id;
        $service->save();
        $this->makePosition($service, $qualification, $helper, 'Turm');
        PositionCandidature::create(['user_id' => $applicant->id, 'position_id' => $this->makePosition($service, $qualification, null, 'Boot')->id]);

        $training = $this->makeTraining($a, $qualification, ['title' => 'Bootskurs', 'location' => 'Hafen', 'content' => '<p>Bitte Schwimmweste mitbringen</p>']);
        Training_user::create(['training_id' => $training->id, 'user_id' => $helper->id, 'position_id' => $training->positions()->value('id')]);

        Passport::actingAs($admin, ['mcp:use']);
        $tools = $this->postMcp('tools/list')->json('result.tools');
        $arguments = $this->argumentsOfAllTools($service, $qualification, $training);
        $this->assertEqualsCanonicalizing(array_keys($arguments), array_column($tools, 'name'), 'Every tool has to be checked here');

        $answers = [json_encode($tools)];
        foreach ($tools as $tool) {
            //persons are no input either
            $this->assertDoesNotMatchRegularExpression('/user|person|name|mail|phone/i', implode(' ', array_keys($tool['inputSchema']['properties'] ?? [])));

            foreach ([true, false] as $dryRun) {
                $answers[] = $answer = $this->postMcp('tools/call', ['name' => $tool['name'], 'arguments' => $arguments[$tool['name']] + ['dry_run' => $dryRun]])
                    ->assertJsonPath('result.isError', false)->getContent();
                $this->assertStringContainsString('client', $answer);
            }
        }

        //errors
        $answers[] = $this->postMcp('tools/call', ['name' => 'change_positions', 'arguments' => ['service_id' => $service->id, 'dry_run' => false,
            'position_ids' => $service->positions()->pluck('id')->all(), 'qualification_id' => $this->makeQualification($a, 'Q2')->id]])
            ->assertJsonPath('result.isError', true)->getContent();
        Position::updating(function () {
            throw new \RuntimeException('Helfernachname');
        });
        $answers[] = $this->postMcp('tools/call', ['name' => 'change_positions', 'arguments' => ['required' => true, 'dry_run' => false] + $arguments['change_positions']])
            ->assertJsonPath('result.isError', true)->getContent();
        Position::flushEventListeners();

        $secrets = ['geheim', '98765432'];
        foreach ([$admin, $helper, $applicant] as $user) {
            array_push($secrets, $user->name, $user->first_name, $user->email, $user->mobilenumber, $user->ical_token);
        }
        foreach (['Seebad', 'Sommerfest', 'Turm', 'Boot', 'Bootskurs', 'Hafen', 'Schwimmweste'] as $text) {
            $this->assertStringContainsString($text, implode("\n", $answers)); //places and comments are allowed
        }
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, implode("\n", $answers));
        }
    }

    public function test_options_only_of_the_current_client()
    {
        $a = $this->makeClient('A');
        $b = $this->makeClient('B');
        $qualification = $this->makeQualification($a, 'Bootsführer', true);
        $tag = $this->makeTag($a, 'Intern', true);
        $this->makeQualification($b, 'Fremd');
        $this->makeTag($b, 'Fremd');

        $this->assertSame([
            'client' => 'A',
            'qualifications' => [['id' => $qualification->id, 'name' => 'Bootsführer', 'short' => 'Bootsführer', 'required_by_default' => true]],
            'tags' => [['id' => $tag->id, 'name' => 'Intern', 'internal' => true]],
        ], $this->ask($this->makeMember($a, true), ListOptions::class));
    }

    public function test_list_services_by_period_and_tag()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a);
        $past = $this->makeService($a, '-1 year');
        $today = $this->makeService($a, 'today 00:00');
        $next = $this->makeService($a, '+3 days', ['comment' => 'Fest']);
        $next->syncTags([$this->makeTag($a, 'Seefest')->id]);
        $this->makePosition($next, $qualification, $admin);
        $this->makePosition($next, $qualification);
        $this->makeService($this->makeClient('B'), '+1 day');
        $ids = fn ($arguments) => array_column($this->ask($admin, ListServices::class, $arguments)['services'], 'id');

        $this->assertSame([$today->id, $next->id], $ids([]));
        $this->assertSame([$next->id], $ids(['page' => 2, 'per_page' => 1]));
        $this->assertSame([$past->id], $ids(['from' => now()->subYears(2)->format('Y-m-d'), 'to' => now()->subMonth()->format('Y-m-d')]));

        $service = $this->ask($admin, ListServices::class, ['tag_ids' => [Tag::sole()->id]])['services'];
        $this->assertSame([[
            'id' => $next->id, 'link' => route('service.edit', $next->id), 'date' => $next->date->format('Y-m-d H:i'), 'end' => null,
            'location' => null, 'comment' => 'Fest', 'hastoauthorize' => true, 'tags' => ['Seefest'],
            'positions' => 2, 'free_positions' => 1, 'free_required_positions' => 1,
        ]], $service);
    }

    public function test_create_service()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $swimmer = $this->makeQualification($a, 'Schwimmer');
        $driver = $this->makeQualification($a, 'Bootsführer', true);
        $arguments = [
            'date' => $this->tomorrow('09:00'), 'end' => $this->tomorrow('18:00'), 'location' => 'See', 'comment' => "Fest\n<b>am See</b>", 'hastoauthorize' => false,
            'tag_ids' => [$this->makeTag($a, 'Intern', true)->id],
            'positions' => [['qualification_id' => $swimmer->id, 'count' => 30, 'comment' => 'Strand'], ['qualification_id' => $driver->id]],
        ];

        //without dry_run = false nothing is saved
        $preview = $this->ask($admin, CreateService::class, $arguments);
        $this->assertSame([0, 0, 0], [Service::count(), Position::count(), ActivityLog::count()]);
        $this->assertSame([
            ['qualification_id' => $swimmer->id, 'qualification' => 'Schwimmer', 'count' => 30, 'required' => false, 'status' => 'free', 'comment' => 'Strand'],
            ['qualification_id' => $driver->id, 'qualification' => 'Bootsführer', 'count' => 1, 'required' => true, 'status' => 'free', 'comment' => null],
        ], $preview['positions']);
        $this->assertSame(['Intern'], $preview['service']['tags']);

        $answer = $this->save($admin, CreateService::class, $arguments);
        $service = Service::sole();
        $this->assertSame([$a->id, $this->tomorrow('09:00:00'), $this->tomorrow('18:00:00'), 'See', 'Fest am See', 0],
            [$service->client_id, (string) $service->date, (string) $service->dateEnd, $service->location, $service->comment, (int) $service->hastoauthorize]);
        $this->assertSame([31, 1, 30], [$service->openpositions()->count(), $service->openpositions_required()->count(), $service->positions()->where('comment', 'Strand')->count()]);
        $this->assertSame(['Intern'], $service->tags->pluck('name')->all());
        $this->assertSame($preview['positions'], $answer['positions']);
        Mail::assertNothingOutgoing();

        //the history names the admin, the service and what was done
        $entry = ActivityLog::sole();
        $this->assertSame([$a->id, $admin->id], [$entry->client_id, $entry->actor_id]);
        $this->assertSame(['Dienst: ' . $service->date->format('d.m.Y H:i') . ' (#' . $service->id . ')', 'Änderung: 31 Positionen angelegt'], $entry->changeLines());
        $this->actingAs($admin, 'web')->get('/activitylog')->assertOk()->assertSee('Dienst mit KI-Assistent angelegt');
    }

    public function test_create_training()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $driver = $this->makeQualification($a, 'Bootsführer');
        $foreign = $this->makeQualification($this->makeClient('B'), 'Fremd');
        $arguments = [
            'title' => 'Funk <b>Kurs</b>', 'date' => $this->tomorrow('09:00'), 'end' => $this->tomorrow('12:00'), 'location' => 'Wache',
            'description' => "Theorie & Praxis\n\n&amp;lt;img src=x onerror=evil()&amp;gt;Bitte &ltimg src=x&gt&l<b></b>t;img src=x&g<b></b>t;Stift mitbringen",
            'tag_ids' => [$this->makeTag($a, 'Technik')->id],
            'positions' => [['qualification_id' => $driver->id, 'points' => 1.5, 'comment' => 'Praxis'], ['qualification_id' => $driver->id]],
        ];
        $this->assertFails($admin, CreateTraining::class, $arguments, 'not switched on');
        $a->forceFill(['module_training' => true])->save();
        $admin = $admin->fresh();

        $preview = $this->ask($admin, CreateTraining::class, $arguments);
        $this->assertFails($admin, CreateTraining::class, ['positions' => [['qualification_id' => $foreign->id]]] + $arguments, 'Unknown qualification id');
        $this->assertFails($admin, CreateTraining::class, ['title' => '<b></b>'] + $arguments, 'title is missing');
        $this->assertSame([0, 0, 0], [Training::count(), Position::count(), ActivityLog::count()]);

        $answer = $this->save($admin, CreateTraining::class, $arguments);
        $training = Training::sole();
        $this->assertSame([$a->id, 'Funk Kurs', $this->tomorrow('09:00:00'), $this->tomorrow('12:00:00'), 'Wache', null, ['Technik']],
            [$training->client_id, $training->title, (string) $training->date, (string) $training->dateEnd, $training->location, $training->sendbydatetime, $training->tags->pluck('name')->all()]);
        $this->assertSame("<p>Theorie &amp; Praxis</p>\n<p>Bitte Stift mitbringen</p>", $training->content);
        $this->assertSame([1.5, 1.0], $training->positions()->orderBy('id')->get()->map(fn ($position) => (float) $position->getCredit->points)->all());
        $this->assertSame([0, 0], [Service::count(), Training_user::count()]);
        $this->assertSame($preview['positions'], $answer['positions']);
        $this->assertSame("Theorie & Praxis\nBitte Stift mitbringen", $preview['training']['description']);
        Mail::assertNothingOutgoing();

        $this->assertSame(['Fortbildung: ' . $training->date->format('d.m.Y H:i') . ' (#' . $training->id . ')', 'Änderung: 2 Positionen angelegt'], ActivityLog::sole()->changeLines());
        $this->actingAs($admin, 'web')->get('/activitylog')->assertOk()->assertSee('Fortbildung mit KI-Assistent angelegt');
        $this->get('/training/' . $training->id . '/edit')->assertOk()->assertSee('Funk Kurs');
    }

    public function test_copy_training()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a);
        $source = $this->makeTraining($a, $qualification, ['date' => Carbon::parse('2020-03-01 18:00'), 'dateEnd' => Carbon::parse('2020-03-01 20:30'), 'location' => 'Wache',
            'content' => '<p><b>Inhalt</b></p>', 'sendbydatetime' => Carbon::parse('2020-02-01 08:00')]);
        $source->syncTags([$this->makeTag($a, 'Technik')->id]);
        Training_user::create(['training_id' => $source->id, 'user_id' => $admin->id, 'position_id' => $source->positions()->value('id')]);
        $arguments = ['training_id' => $source->id, 'date' => $this->tomorrow('19:00')];

        $this->assertSame([$source->id], array_column($this->ask($admin, ListTrainings::class, ['from' => '2020-01-01'])['trainings'], 'id'));
        $this->assertSame('Inhalt', $this->ask($admin, GetTraining::class, ['training_id' => $source->id])['training']['description']);
        $this->ask($admin, CopyTraining::class, $arguments);
        $this->assertSame([1, 1], [Training::count(), Position::count()]);

        $copy = Training::findOrFail($this->save($admin, CopyTraining::class, $arguments)['training']['id']);
        $this->assertSame([$this->tomorrow('19:00:00'), $this->tomorrow('21:30:00'), 'Kurs', 'Wache', '<p><b>Inhalt</b></p>', null, ['Technik']],
            [(string) $copy->date, (string) $copy->dateEnd, $copy->title, $copy->location, $copy->content, $copy->sendbydatetime, $copy->tags->pluck('name')->all()]);
        $position = $copy->positions()->sole();
        $this->assertSame([$qualification->id, 'Praxis', 2.5], [$position->qualification_id, $position->comment, (float) $position->getCredit->points]);
        $this->assertSame(1, Training_user::count()); //nobody takes part in the copy

        $changed = $this->save($admin, CopyTraining::class, ['title' => 'Neu', 'description' => 'Anders'] + $arguments)['training']['id'];
        $this->assertSame(['Neu', '<p>Anders</p>'], array_values(Training::find($changed)->only('title', 'content')));
    }

    public function test_create_news()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $helper = $this->makeMember($a);
        $blocked = $this->makeMember($a);
        Client_user::where('user_id', $blocked->id)->update(['approved' => false]);
        $driver = $this->makeQualification($a, 'Bootsführer');
        Qualification_user::create(['qualification_id' => $driver->id, 'user_id' => $helper->id]);
        $arguments = ['title' => 'Sommerfest', 'recipients' => 'everybody', 'text' => "Hallo & willkommen\n<script>evil()</script>&ltimg src=x&gtInfos: <fest@example.org> <https://example.org/a?b=c>", 'tag_ids' => [$this->makeTag($a, 'Feste')->id]];

        $preview = $this->ask($admin, CreateNews::class, $arguments);
        $this->assertSame(['everybody in the client', '2', ['Feste']], [$preview['mail_to'], $preview['mail_count'], $preview['news']['tags']]);
        $text = 'evil()Infos: fest@example.org https://example.org/a?b=c';
        $this->assertSame("Hallo & willkommen\n" . $text, $preview['news']['text']); //what is sent, not what was typed
        $foreign = $this->makeQualification($this->makeClient('B'), 'Fremd');
        //never everybody instead
        foreach ([['qualification_ids' => [$foreign->id], 'recipients' => 'qualifications'], ['qualification_ids' => [$driver->id]], ['qualification_id' => $driver->id],
            ['recipients' => 'qualifications'], ['recipients' => 'qualifications', 'qualification_ids' => []], ['recipients' => null]] as $wrong) {
            $this->assertFails($admin, CreateNews::class, $wrong + $arguments, isset($wrong['qualification_ids'][0]) && $wrong['qualification_ids'][0] == $foreign->id ? 'Unknown qualification id' : 'field');
        }
        $this->assertFails($admin, CreateNews::class, ['text' => '<p> </p>'] + $arguments, 'text is missing');
        $this->assertSame([0, 0], [News::count(), ActivityLog::count()]);
        Mail::assertNothingOutgoing();

        $this->save($admin, CreateNews::class, $arguments);
        $news = News::sole();
        $this->assertSame([$a->id, $admin->id, '<p>Hallo &amp; willkommen</p>' . "\n" . '<p>' . $text . '</p>', ['Feste']], [$news->client_id, $news->user_id, $news->content, $news->tags->pluck('name')->all()]);
        Mail::assertQueued(NewsToMail::class, 2);
        $this->assertFails($admin, CreateNews::class, $arguments, 'already published');
        Mail::assertQueued(NewsToMail::class, 2);
        $this->assertSame('Änderung: Mail an alle', ActivityLog::sole()->changeLines()[1]);

        $answer = $this->save($admin, CreateNews::class, ['title' => 'Boot', 'recipients' => 'qualifications', 'qualification_ids' => [$driver->id]] + $arguments);
        $this->assertSame(['members with: Bootsführer', '1'], [$answer['mail_to'], $answer['mail_count']]);
        Mail::assertQueued(NewsToMail::class, fn ($mail) => $mail->hasTo($helper->email) && News::latest('id')->first()->title === 'Boot');
        Mail::assertQueued(NewsToMail::class, 3);

        //an error with the mails comes after saving, so a second try would be wrong
        Event::listen(OnCreateNews::class, fn () => throw new \RuntimeException('mail server'));
        $this->assertFails($admin, CreateNews::class, ['title' => 'Fehler'] + $arguments, 'was published, but');
    }

    public function test_create_calendar_entry()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $arguments = ['title' => 'Vorstand <b>trifft sich</b>', 'date' => $this->tomorrow('19:00'), 'end' => $this->tomorrow('21:00'), 'location' => 'Wache'];

        $this->ask($admin, CreateCalendarEntry::class, $arguments);
        $this->assertFails($admin, CreateCalendarEntry::class, ['date' => '2020-01-01 10:00'] + $arguments, 'date');
        $this->assertSame([0, 0], [Calendar::count(), ActivityLog::count()]);

        $this->save($admin, CreateCalendarEntry::class, $arguments);
        $calendar = Calendar::sole();
        $this->assertSame([$a->id, 'Vorstand trifft sich', $this->tomorrow('19:00:00'), $this->tomorrow('21:00:00'), 'Wache', ''],
            [$calendar->client_id, $calendar->title, (string) $calendar->date, (string) $calendar->dateEnd, $calendar->location, $calendar->verantwortlicher]);
        $this->assertSame(['Termin: ' . $calendar->date->format('d.m.Y H:i') . ' (#' . $calendar->id . ')'], ActivityLog::sole()->changeLines());
        $this->actingAs($admin, 'web')->get('/calendar')->assertOk()->assertSee('Vorstand trifft sich');
        $this->get('/calendar/' . $calendar->id . '/edit')->assertOk();
    }

    public function test_wrong_data_saves_nothing()
    {
        $a = $this->makeClient('A');
        $b = $this->makeClient('B');
        $admin = $this->makeMember($a, true);
        $own = $this->makeQualification($a, 'Schwimmer');
        $foreign = $this->makeQualification($b, 'Fremd');
        $valid = ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => $own->id]]];

        foreach ([
            [['positions' => [['qualification_id' => $foreign->id]]], 'Unknown qualification id: ' . $foreign->id . '. Nothing was saved. Valid ids: ' . $own->id . ' = Schwimmer.'],
            [['positions' => [['qualification_id' => $own->id, 'count' => 30], ['qualification_id' => $own->id, 'count' => 21]]], 'These are 51 positions, at most 50'],
            [['tag_ids' => [$tag = $this->makeTag($b, 'Fremd')->id]], 'Unknown tag id: ' . $tag],
            [['date' => Carbon::yesterday()->format('Y-m-d 10:00')], 'date'],
            [['date' => '12.07.2099'], 'date'],
            [['date' => now()->addYears(3)->addDay()->format('Y-m-d H:i')], 'more than 3 years ahead'],
            [['end' => $this->tomorrow('09:00')], 'end'],
            [['end' => Carbon::parse('tomorrow 10:01')->addDays(31)->format('Y-m-d H:i')], 'longer than 31 days'],
        ] as [$wrong, $message]) {
            $this->assertFails($admin, CreateService::class, $wrong + $valid, $message);
        }
        $this->assertSame([0, 0], [Service::count(), Position::count()]);
    }

    public function test_an_error_while_writing_leaves_nothing_behind()
    {
        $a = $this->makeClient('A');
        $id = $this->makeQualification($a)->id;
        $count = 0;
        Position::creating(function () use (&$count) {
            if (++$count == 3) {
                throw new \RuntimeException('broken');
            }
        });

        try {
            $this->assertFails($this->makeMember($a, true), CreateService::class, ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => $id, 'count' => 5]]], 'Nothing was saved');
        } finally {
            Position::flushEventListeners();
        }
        $this->assertSame([3, 0, 0, 0], [$count, Service::count(), Position::count(), ActivityLog::count()]);
    }

    public function test_copy_service()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a);
        $source = $this->makeService($a, '2020-07-11 20:00', ['dateEnd' => Carbon::parse('2020-07-12 02:30'), 'location' => 'See', 'comment' => "Seefest\nabends", 'hastoauthorize' => 0]);
        $source->syncTags([$this->makeTag($a, 'Seefest')->id]);
        $this->makePosition($source, $qualification, $admin, 'Turm');
        $this->makePosition($source, $qualification);
        $arguments = ['service_id' => $source->id, 'date' => $this->tomorrow('21:00')];

        $this->assertSame(2, $this->ask($admin, CopyService::class, $arguments)['positions_total']);
        $this->assertSame([1, 2], [Service::count(), Position::count()]);

        $copy = Service::findOrFail($this->save($admin, CopyService::class, $arguments)['service']['id']);
        $this->assertSame([$this->tomorrow('21:00:00'), Carbon::parse('tomorrow')->addDay()->format('Y-m-d 03:30:00')], [(string) $copy->date, (string) $copy->dateEnd]);
        $this->assertSame(['See', 'Seefest abends', 0, ['Seefest']], [$copy->location, $copy->comment, (int) $copy->hastoauthorize, $copy->tags->pluck('name')->all()]);
        $this->assertSame(['Turm', null], $copy->positions()->orderBy('id')->pluck('comment')->all());
        $this->assertSame([0, 0], [$copy->assignpositions()->count(), (int) $copy->positions()->sum('service_focal')]);
        $this->assertSame(1, $source->assignpositions()->count());
        Mail::assertNothingOutgoing();

        $answer = $this->save($admin, CopyService::class, ['comment' => 'Neu', 'end' => $this->tomorrow('22:00')] + $arguments);
        $this->assertSame([1, $this->tomorrow('22:00')], [$answer['other_services_on_this_day'], $answer['service']['end']]);
        $this->assertSame('Neu', Service::find($answer['service']['id'])->comment);
    }

    public function test_add_positions_up_to_the_limit()
    {
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $id = $this->makeQualification($a)->id;
        $service = $this->makeService($a, '+1 day');
        $add = fn ($count) => ['service_id' => $service->id, 'positions' => [['qualification_id' => $id, 'count' => $count]]];

        $this->ask($admin, AddPositions::class, $add(20));
        $this->assertSame(0, $service->positions()->count());
        $this->save($admin, AddPositions::class, $add(20));
        $this->assertSame([20, 20], array_values(array_intersect_key($this->save($admin, AddPositions::class, $add(20)), ['positions_before' => 1, 'added_total' => 1])));
        $this->assertFails($admin, AddPositions::class, $add(11), 'The service already has 40 positions, at most 50');
        $this->assertSame([40, 2], [$service->positions()->count(), ActivityLog::count()]);
    }

    public function test_change_positions()
    {
        Mail::fake();
        $a = $this->makeClient('A');
        $admin = $this->makeMember($a, true);
        $old = $this->makeQualification($a, 'Alt');
        $new = $this->makeQualification($a, 'Neu');
        $service = $this->makeService($a, '+1 day');
        $free = [$this->makePosition($service, $old, null, 'Turm')->id, $this->makePosition($service, $old)->id];
        $assigned = $this->makePosition($service, $old, $admin, 'bleibt');
        $wanted = $this->makePosition($service, $old);
        PositionCandidature::create(['user_id' => $admin->id, 'position_id' => $wanted->id]);
        $arguments = ['service_id' => $service->id, 'position_ids' => $free, 'qualification_id' => $new->id, 'required' => false, 'comment' => 'Strand'];
        $values = fn ($id) => array_values(Position::find($id)->only('qualification_id', 'requiredposition', 'comment'));

        $preview = $this->ask($admin, ChangePositions::class, $arguments);
        $this->assertSame([2, 1, [2]], [$preview['changed_total'], $preview['existing_comments_lost'], array_column($preview['after'], 'count')]);
        $this->assertSame([$old->id, 1, 'Turm'], $values($free[0]));

        $this->save($admin, ChangePositions::class, $arguments);
        $this->assertSame([[$new->id, 0, 'Strand'], [$new->id, 0, 'Strand']], [$values($free[0]), $values($free[1])]);
        $this->assertSame([$old->id, 1, 'bleibt'], $values($assigned->id));
        $this->assertSame('Änderung: 2 Positionen geändert (Qualifikation, Pflicht, Bemerkung)', ActivityLog::sole()->changeLines()[1]);

        //null is "not given", an empty text removes the comment
        $this->save($admin, ChangePositions::class, ['qualification_id' => null, 'required' => null, 'comment' => ''] + $arguments);
        $this->assertSame([$new->id, 0, null], $values($free[0]));

        //persons keep their qualification, but the other values can be changed
        foreach ([$assigned, $wanted] as $position) {
            $this->assertFails($admin, ChangePositions::class, ['position_ids' => [$free[0], $position->id]] + $arguments, 'not for these: ' . $position->id);
            $this->save($admin, ChangePositions::class, ['service_id' => $service->id, 'position_ids' => [$position->id], 'required' => false]);
            $this->assertSame([$old->id, 0], array_slice($values($position->id), 0, 2));
        }
        Mail::assertNothingOutgoing();

        $other = $this->makePosition($this->makeService($a, '+2 days'), $old);
        $this->assertFails($admin, ChangePositions::class, ['position_ids' => [$free[0], $other->id]] + $arguments, 'no positions with these ids: ' . $other->id);
        $this->assertFails($admin, ChangePositions::class, ['service_id' => $service->id, 'position_ids' => $free], 'Nothing to change');
    }

    public function test_past_services_and_services_of_other_clients_stay_as_they_are()
    {
        $a = $this->makeClient('A');
        $b = $this->makeClient('B');
        $admin = $this->makeMember($a, true);
        $qualification = $this->makeQualification($a);
        foreach ([[$this->makeService($a, '-1 day'), 'in the past', ['add_positions', 'change_positions']],
            [$this->makeService($b, '+1 day'), 'There is no service', ['get_service', 'copy_service', 'add_positions', 'change_positions']]] as [$service, $message, $names]) {
            $this->makePosition($service, $qualification);
            foreach ($names as $name) {
                $this->assertFails($admin, 'App\\Mcp\\Tools\\' . Str::studly($name), $this->argumentsOfAllTools($service, $qualification)[$name], $message);
            }
        }
        $training = $this->makeTraining($b, $this->makeQualification($b));
        $a->forceFill(['module_training' => true])->save();
        $this->assertSame([], $this->ask($admin->fresh(), ListTrainings::class)['trainings']);
        foreach ([GetTraining::class, CopyTraining::class] as $tool) {
            $this->assertFails($admin->fresh(), $tool, ['training_id' => $training->id, 'date' => $this->tomorrow()], 'There is no training');
        }
        $training->delete();
        $this->assertSame([2, 2, 2], [Service::count(), Position::count(), Position::where('requiredposition', 1)->count()]);
    }

    public function test_tags_of_other_clients_stay_hidden_even_with_wrong_data()
    {
        $a = $this->makeClient('A');
        $qualification = $this->makeQualification($a);
        $service = $this->makeService($a, '+1 day');
        $this->makePosition($service, $qualification);
        $training = $this->makeTraining($a, $qualification);
        $admin = $this->makeMember($a->fresh(), true);
        $own = $this->makeTag($a, 'Eigen');
        $foreign = $this->makeTag($this->makeClient('B'), 'Fremd');
        foreach ([$service, $training] as $object) {
            $object->tags()->attach([$own->id, $foreign->id]);
        }

        foreach ([[CopyService::class, 'service'], [CopyTraining::class, 'training']] as [$tool, $key]) {
            $answer = $this->save($admin, $tool, [$key . '_id' => $$key->id, 'date' => $this->tomorrow()]);
            $this->assertSame([['Eigen'], ['Eigen']], [$answer['copied_from']['tags'], $answer[$key]['tags']]);
        }
    }

    public function test_rights_are_checked_at_every_call()
    {
        $a = $this->makeClient('A');
        $service = $this->makeService($a, '+1 day');
        $this->makePosition($service, $qualification = $this->makeQualification($a));
        $denied = function (User $user) use ($service, $qualification) {
            foreach ($this->argumentsOfAllTools($service, $qualification) as $name => $arguments) {
                $this->assertFails($user->fresh(), 'App\\Mcp\\Tools\\' . Str::studly($name), $arguments, 'Not allowed');
            }
            $this->assertSame([1, 1, 0, 0], [Service::count(), Position::count(), News::count(), Calendar::count()]);
        };

        $denied($this->makeMember($a));                                                       //no admin
        $denied($this->makeMember($a, true, ['approved' => 0]));                              //account not approved
        $denied($this->makeMember($this->makeClient('B'), true, ['currentclient_id' => $a->id])); //admin of another client

        $admin = $this->makeMember($a, true);
        $this->ask($admin, ListServices::class);
        Client_user::where('user_id', $admin->id)->update(['approved' => false]);
        $denied($admin);
        Client_user::where('user_id', $admin->id)->update(['approved' => true, 'isAdmin' => false]);
        $denied($admin);
    }

    public function test_created_services_and_trainings_are_announced_by_push()
    {
        config(['webpush.vapid.public_key' => 'x', 'webpush.vapid.private_key' => 'x']);
        Queue::fake();
        $a = $this->makeClient('A');
        $a->forceFill(['module_training' => true])->save();
        $admin = $this->makeMember($a, true);
        $arguments = ['date' => $this->tomorrow(), 'positions' => [['qualification_id' => $this->makeQualification($a)->id]]];

        $this->ask($admin, CreateService::class, $arguments); //only a preview
        Queue::assertNotPushed(PushCreated::class);
        $this->save($admin, CreateService::class, $arguments);
        Queue::assertPushedTimes(PushCreated::class, 1);
        $this->save($admin, CreateTraining::class, ['title' => 'Kurs'] + $arguments);
        Queue::assertPushedTimes(PushCreated::class, 2);
    }

    public function test_pages_print_old_texts_escaped()
    {
        $a = $this->makeClient('A');
        $service = $this->makeService($a, '+1 day', ['comment' => '</textarea><script>evil()</script>']);
        $this->makePosition($service, $this->makeQualification($a), null, '<script>evil()</script>');
        foreach (['/service', '/calendar', '/service/' . $service->id . '/edit'] as $url) {
            $this->actingAs($this->makeMember($a, true), 'web')->get($url)->assertOk()->assertDontSee('<script>evil()', false)->assertSee('evil()');
        }
    }
}
