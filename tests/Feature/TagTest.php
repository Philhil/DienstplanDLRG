<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\News;
use App\Qualification;
use App\Service;
use App\Tag;
use App\Training;
use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Tags belong to a client: its admins manage them, its members see them, except those of users. */
class TagTest extends TestCase
{
    use RefreshDatabase, UsesClients {
        UsesClients::setUp as private setUpClients;
    }

    private $client;
    private $other;
    private $admin;
    private $member;
    private $foreignAdmin;

    protected function setUp(): void
    {
        $this->setUpClients();

        $this->client = $this->makeClient('A');
        $this->client->module_training = true;
        $this->client->save();
        $this->other = $this->makeClient('B');
        $this->admin = $this->makeMember($this->client, true);
        $this->member = $this->makeMember($this->client);
        $this->foreignAdmin = $this->makeMember($this->other, true);
    }

    private function makeTag($name, ?Client $client = null, $sortorder = 0, $internal = false)
    {
        $tag = new Tag(['name' => $name, 'color' => 'bg-teal', 'sortorder' => $sortorder, 'internal' => $internal]);
        $tag->client_id = ($client ?? $this->client)->id;
        $tag->save();

        return $tag;
    }

    private function tagList()
    {
        return '/client/' . $this->client->id . '#tags';
    }

    private function makeInternalTag($name, ?Client $client = null)
    {
        return $this->makeTag($name, $client, 0, true);
    }

    private function tagged($object, Tag ...$tags)
    {
        $object->client_id = $object->client_id ?? $this->client->id;
        $object->save();
        $object->syncTags(collect($tags)->pluck('id')->all());

        return $object;
    }

    private function makeService($comment, Tag ...$tags)
    {
        return $this->tagged(new Service(['date' => Carbon::tomorrow(), 'comment' => $comment]), ...$tags);
    }

    private function makeTraining($title, Tag ...$tags)
    {
        return $this->tagged(new Training(['date' => Carbon::tomorrow(), 'title' => $title, 'content' => '']), ...$tags);
    }

    private function makeNews($title, Tag ...$tags)
    {
        return $this->tagged(new News(['title' => $title, 'content' => 'Text']), ...$tags);
    }

    private function makeQualification($name, Tag ...$tags)
    {
        return $this->tagged(new Qualification(['name' => $name, 'short' => substr($name, 0, 5)]), ...$tags);
    }

    private function membership(User $user, ?Client $client = null)
    {
        return Client_user::where(['user_id' => $user->id, 'client_id' => ($client ?? $this->client)->id])->first();
    }

    private function makeTrainingEditor()
    {
        $editor = $this->makeMember($this->client);
        Client_user::where('user_id', $editor->id)->update(['isTrainingEditor' => true]);

        return $editor;
    }

    private function serviceForm(array $data = [])
    {
        $qualification = $this->makeQualification('Quali' . uniqid());

        return $data + [
            'date' => Carbon::tomorrow()->setTime(9, 0)->format('d m Y H:i'),
            'dateEnd' => Carbon::tomorrow()->setTime(17, 0)->format('d m Y H:i'),
            'hastoauthorize' => 1, 'comment' => 'Neu', 'location' => '',
            'qualification' => [$qualification->id], 'user' => ['null'],
            'position_comment' => [''], 'position_required' => [0], 'service_focal' => [0],
        ];
    }

    private function trainingForm(array $data = [])
    {
        return $data + ['date' => Carbon::tomorrow()->format('d m Y H:i'), 'title' => 'Neu'];
    }

    private function userForm(User $user, array $data = [])
    {
        return $data + ['name' => $user->name, 'first_name' => $user->first_name, 'email' => $user->email];
    }

    private function names($object)
    {
        return $object->tags()->pluck('name')->all();
    }

    public function test_only_admins_of_the_client_manage_tags()
    {
        $tag = $this->makeTag('Bestand');
        $data = ['name' => 'Neu', 'color' => 'bg-red'];
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);

        foreach ([$this->member, $this->makeTrainingEditor(), $superadmin] as $user) {
            $this->actingAs($user)->get('/tag')->assertStatus(402);
            $this->actingAs($user)->get('/tag/create')->assertStatus(402);
            $this->actingAs($user)->post('/tag', $data)->assertStatus(402);
        }
        foreach ([$this->member, $superadmin, $this->foreignAdmin] as $user) {
            $this->actingAs($user)->get("/tag/$tag->id/edit")->assertStatus(402);
            $this->actingAs($user)->put("/tag/$tag->id", $data)->assertStatus(402);
            $this->actingAs($user)->delete("/tag/$tag->id")->assertStatus(402);
        }
        $this->actingAs($this->foreignAdmin)->get('/client/' . $this->other->id)->assertOk()->assertSee('Mit Tags können')->assertDontSee('Bestand');
        $this->assertSame(['Bestand'], Tag::pluck('name')->all());

        $this->actingAs($this->admin)->get('/tag/create')->assertOk();
        $this->actingAs($this->admin)->post('/tag', $data + ['client_id' => $this->other->id])->assertRedirect($this->tagList());
        $new = Tag::where('name', 'Neu')->firstOrFail();
        $this->assertEquals($this->client->id, $new->client_id);
        $this->actingAs($this->admin)->get("/tag/$new->id/edit")->assertOk()->assertSee('Neu');
        $this->actingAs($this->admin)->put("/tag/$new->id", ['name' => 'Anders', 'color' => 'bg-blue', 'sortorder' => 7])->assertRedirect($this->tagList());
        $this->assertSame(['Anders', 'bg-blue', 7], array_values($new->fresh()->only('name', 'color', 'sortorder')));
    }

    public function test_name_is_unique_per_client_and_color_from_the_list()
    {
        $tag = $this->makeTag('Doppelt');
        $this->makeTag('Woanders', $this->other);
        $this->actingAs($this->admin);

        $this->post('/tag', ['name' => 'Doppelt', 'color' => 'bg-red'])->assertSessionHasErrors('name');
        $this->post('/tag', ['name' => '', 'color' => 'bg-red'])->assertSessionHasErrors('name');
        $this->post('/tag', ['name' => 'Bunt', 'color' => '"><script>'])->assertSessionHasErrors('color');
        $this->post('/tag', ['name' => 'Bunt', 'color' => 'bg-red', 'sortorder' => -1])->assertSessionHasErrors('sortorder');
        $this->put("/tag/$tag->id", ['name' => 'Doppelt', 'color' => 'bg-red'])->assertSessionHasNoErrors();
        $this->post('/tag', ['name' => 'Woanders', 'color' => 'bg-red'])->assertSessionHasNoErrors();
        $this->assertSame(3, Tag::count());
    }

    public function test_list_is_on_the_page_of_the_current_client()
    {
        $this->makeTag('Eigener');
        $this->makeTag('Fremder', $this->other);

        $this->actingAs($this->admin)->get('/tag')->assertRedirect($this->tagList());
        $this->get('/client/' . $this->client->id)->assertOk()->assertSee('Eigener')->assertDontSee('Fremder');
        $this->get('/client/' . $this->other->id)->assertStatus(402);
        $this->actingAs($this->member)->get('/client/' . $this->client->id)->assertStatus(402);

        //a superadmin sees the page of every client, but tags are managed in the current client by its admins
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        foreach ([$this->client, $this->other] as $client) {
            $this->actingAs($superadmin)->get('/client/' . $client->id)->assertOk()->assertDontSee('Mit Tags können');
        }
    }

    public function test_deleting_a_tag_shows_its_use_and_leaves_no_orphans()
    {
        $tag = $this->makeTag('Weg');
        $service = $this->makeService('Dienst', $tag);
        $this->makeNews('Nachricht', $tag);

        $this->actingAs($this->admin)->get($this->tagList())->assertOk()->assertSee('bei 2 Einträgen verwendet');
        $this->get("/tag/$tag->id/delete")->assertNotFound();
        $this->delete("/tag/$tag->id")->assertRedirect($this->tagList());
        $this->assertSame(0, DB::table('taggables')->count());
        $this->assertNotNull($service->fresh());
    }

    public function test_service_on_several_dates_gets_the_tags_everywhere()
    {
        $tags = [$this->makeTag('Eins'), $this->makeTag('Zwei')];
        $data = $this->serviceForm([
            'tags' => ['', $tags[0]->id, $tags[1]->id],
            'calendar_dates' => [Carbon::today()->addDays(8)->format('Y-m-d'), Carbon::today()->addDays(15)->format('Y-m-d')],
        ]);

        $this->actingAs($this->admin)->get('/service/create')->assertOk()->assertSee('Eins');
        $this->post('/service', $data)->assertRedirect();
        $this->assertSame(3, Service::count());
        foreach (Service::all() as $service) {
            $this->assertSame(['Eins', 'Zwei'], $this->names($service));
        }
    }

    public function test_tags_are_changed_only_if_the_form_has_them()
    {
        $tag = $this->makeTag('Alt');
        $new = $this->makeTag('Neu');
        $service = $this->makeService('Dienst', $tag);
        $this->actingAs($this->admin);

        $html = $this->get("/service/$service->id/edit")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="' . $tag->id . '" data-content="[^"]*bg-teal[^"]*" +selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="' . $new->id . '" data-content="[^"]*" +selected/', $html);
        $this->put("/service/$service->id", $this->serviceForm())->assertRedirect();
        $this->assertSame(['Alt'], $this->names($service));
        $this->put("/service/$service->id", $this->serviceForm(['tags' => ['', $new->id]]))->assertRedirect();
        $this->assertSame(['Neu'], $this->names($service));
        $this->put("/service/$service->id", $this->serviceForm(['tags' => ['']]))->assertRedirect();
        $this->assertSame([], $this->names($service));
    }

    public function test_foreign_tags_are_refused_and_nothing_is_saved()
    {
        $foreign = ['tags' => [$this->makeTag('Fremd', $this->other)->id]];
        $service = $this->makeService('Dienst');
        $training = $this->makeTraining('Fortbildung');
        $news = $this->makeNews('Nachricht');
        $qualification = $this->makeQualification('Quali');
        $form = $this->serviceForm($foreign);
        $quali = ['name' => 'Neu', 'short' => 'N'] + $foreign;
        $this->actingAs($this->admin);

        $this->post('/service', $form)->assertStatus(402);
        $this->put("/service/$service->id", $form)->assertStatus(402);
        $this->post('/training', $this->trainingForm($foreign))->assertStatus(402);
        $this->put("/training/$training->id", $this->trainingForm($foreign))->assertStatus(402);
        $this->post('/news', ['title' => 'Neu', 'content' => 'x'] + $foreign)->assertStatus(402);
        $this->put("/news/$news->id", ['title' => 'Neu', 'content' => 'x'] + $foreign)->assertStatus(402);
        $this->post('/qualification', $quali)->assertStatus(402);
        $this->post('/qualification', ['id' => $qualification->id] + $quali)->assertStatus(402);
        $this->put('/user/' . $this->member->id, $this->userForm($this->member, ['name' => 'Neu'] + $foreign))->assertStatus(402);

        $this->assertSame(['Dienst'], Service::pluck('comment')->all());
        $this->assertSame(['Fortbildung'], Training::pluck('title')->all());
        $this->assertSame(['Nachricht'], News::pluck('title')->all());
        $this->assertSame(0, Qualification::where('name', 'Neu')->count());
        $this->assertNotSame('Neu', $this->member->fresh()->name);
        $this->assertSame(0, DB::table('taggables')->count());
    }

    public function test_training_editor_sets_tags_of_trainings_only()
    {
        $tag = $this->makeTag('Kurs');
        $tags = ['tags' => ['', $tag->id]];
        $service = $this->makeService('Dienst');
        $news = $this->makeNews('Nachricht');
        $this->actingAs($this->makeTrainingEditor());

        $this->get('/training/create')->assertOk()->assertSee('Kurs');
        $this->post('/training', $this->trainingForm($tags))->assertRedirect();
        $training = Training::firstOrFail();
        $this->assertSame(['Kurs'], $this->names($training));
        $this->get("/training/$training->id/edit")->assertOk();
        $this->put("/training/$training->id", $this->trainingForm(['tags' => ['']]))->assertRedirect();
        $this->assertSame([], $this->names($training));

        $this->put("/service/$service->id", $this->serviceForm($tags))->assertStatus(402);
        $this->put("/news/$news->id", ['title' => 'x', 'content' => 'x'] + $tags)->assertStatus(402);
        $this->actingAs($this->member)->put("/training/$training->id", $this->trainingForm($tags))->assertStatus(402);
        $this->actingAs($this->foreignAdmin)->put("/service/$service->id", $this->serviceForm($tags))->assertStatus(402);
        $this->assertSame(0, DB::table('taggables')->count());
    }

    public function test_members_filter_services_by_any_of_the_tags()
    {
        $red = $this->makeTag('Wache');
        $blue = $this->makeTag('Boot');
        $this->makeService('NurWache', $red);
        $this->makeService('Beides', $red, $blue);
        $this->makeService('NurBoot', $blue);
        $this->makeService('Ohne');
        $foreign = $this->makeTag('Fremd', $this->other);

        foreach ([$this->member, $this->admin] as $user) {
            $this->actingAs($user);
            $this->get('/service')->assertOk()->assertSee('<span class="label tag bg-teal">Wache</span>', false)
                ->assertSee('Ohne')->assertDontSee('Fremd');
            $this->get("/service?tags[]=$red->id")->assertSee('NurWache')->assertSee('Beides')->assertDontSee('NurBoot')->assertDontSee('Ohne');
            $both = $this->get("/service?tags[]=$red->id&tags[]=$blue->id")->assertSee('NurWache')->assertSee('NurBoot')->assertDontSee('Ohne');
            $this->assertCount(3, $both->viewData('services'));
            $this->get('/service')->assertSee('Ohne'); //a plain link is not remembered
            $this->get("/service?tags[]=$foreign->id")->assertOk()->assertSee('Ohne');
            $this->get('/service?tags[][]=x&tags[]=y')->assertOk()->assertSee('Ohne');
            $this->get('/service?tags=' . $blue->id)->assertOk()->assertDontSee('Ohne');
        }
    }

    public function test_service_list_remembers_the_filter_of_each_user()
    {
        $watch = $this->makeTag('SanDienst');
        $boat = $this->makeTag('Boot');
        $this->makeService('MitSan', $watch);
        $this->makeService('MitBoot', $boat);
        $foreign = $this->makeTag('Fremd', $this->other);

        $this->actingAs($this->member)->get('/service')->assertDontSee('Gefiltert nach');
        $this->get("/service?filter=1&tags[]=$watch->id&tags[]=$foreign->id")->assertRedirect('/service');
        $this->get('/service')->assertOk()->assertSee('Gefiltert nach')->assertSee('MitSan')->assertDontSee('MitBoot');
        $this->get("/service?tags[]=$boat->id")->assertSee('MitBoot')->assertDontSee('MitSan');
        $this->get('/service')->assertSee('MitSan')->assertDontSee('MitBoot');
        $this->assertSame(1, DB::table('user_filter_tags')->count());
        $this->actingAs($this->admin)->get('/service')->assertSee('MitSan')->assertSee('MitBoot'); //only for the own list

        $this->actingAs($this->member)->get("/service?filter=1&tags[]=$boat->id");
        $this->get('/service')->assertSee('MitBoot')->assertDontSee('MitSan');
        $this->get('/service?filter=1')->assertRedirect('/service');
        $this->get('/service')->assertSee('MitSan')->assertSee('MitBoot')->assertDontSee('Gefiltert nach');
    }

    public function test_trainings_remember_their_own_filter()
    {
        $course = $this->makeTag('Kurs');
        $watch = $this->makeTag('SanDienst');
        $this->makeService('DienstSan', $watch);
        $this->makeService('DienstKurs', $course);
        $this->makeTraining('LehrgangKurs', $course);
        $this->makeTraining('LehrgangSan', $watch);

        foreach ([$this->member, $this->admin] as $user) {
            $this->actingAs($user)->get("/training?filter=1&tags[]=$course->id&sort=tag")->assertRedirect('/training?sort=tag');
            $this->get('/training')->assertOk()->assertSee('Gefiltert nach')->assertSee('alle Fortbildungen anzeigen')
                ->assertSee('LehrgangKurs')->assertDontSee('LehrgangSan');
            $this->get('/service')->assertSee('DienstSan')->assertSee('DienstKurs')->assertDontSee('Gefiltert nach');

            $this->get("/service?filter=1&tags[]=$watch->id");
            $this->get('/service?filter=1'); //resetting one list keeps the other one
            $this->get('/training')->assertDontSee('LehrgangSan');
            $this->get('/training?filter=1')->assertRedirect('/training');
            $this->get('/training')->assertSee('LehrgangKurs')->assertSee('LehrgangSan')->assertDontSee('Gefiltert nach');
        }
    }

    public function test_remembered_filter_never_hides_services_without_a_reason()
    {
        $tag = $this->makeTag('SanDienst');
        $this->makeService('Ohne');
        $this->actingAs($this->member)->get("/service?filter=1&tags[]=$tag->id");
        $this->get('/service')->assertDontSee('Ohne')->assertSee('Aktuell keine Dienste mit diesen Tags');

        $tag->update(['internal' => true]);
        $this->get('/service')->assertSee('Ohne')->assertDontSee('SanDienst');

        $tag->update(['internal' => false]);
        $tag->delete();
        $this->get('/service')->assertSee('Ohne');
        $this->assertSame(0, DB::table('user_filter_tags')->count());
    }

    public function test_remembered_filter_is_kept_for_each_client()
    {
        $own = $this->makeTag('SanDienst');
        $foreign = $this->makeTag('Fremd', $this->other);
        $membership = new Client_user(['client_id' => $this->other->id, 'user_id' => $this->member->id]);
        $membership->approved = true;
        $membership->save();

        $this->actingAs($this->member)->get("/service?filter=1&tags[]=$own->id");
        $this->member->currentclient_id = $this->other->id;
        $this->member->save();
        $this->assertSame([], $this->get('/service')->assertOk()->viewData('filterTags'));
        $this->get("/service?filter=1&tags[]=$foreign->id");
        $this->get('/service?filter=1');
        $this->member->currentclient_id = $this->client->id;
        $this->member->save();
        $this->assertSame([$own->id], $this->get('/service')->viewData('filterTags'));
    }

    public function test_name_in_the_selection_is_not_run_as_html()
    {
        $this->makeTag('<b>Wache</b>');
        $html = $this->actingAs($this->member)->get('/service')->assertOk()->assertDontSee('<b>Wache</b>', false)->getContent();

        //the script of the selection inserts the value of data-content as HTML
        preg_match('/data-content="([^"]*)"/', $html, $match);
        $this->assertSame('<span class="tag-dot bg-teal"></span>&lt;b&gt;Wache&lt;/b&gt;', html_entity_decode($match[1]));
    }

    public function test_filter_and_sorting_work_with_paging()
    {
        $late = $this->makeTag('Anfang', null, 5);
        $early = $this->makeTag('Zuletzt', null, 1);
        for ($i = 0; $i < 16; $i++) {
            $this->makeNews('Mit' . $i, $late);
        }
        $this->makeNews('Andere', $early);
        $this->makeNews('Ohne');
        $this->actingAs($this->member);

        $page = $this->get("/news?tags[]=$late->id&sort=tag")->assertOk()->assertDontSee('Andere')->viewData('newss');
        $this->assertSame([15, 16], [$page->count(), $page->total()]);
        parse_str(parse_url($page->nextPageUrl(), PHP_URL_QUERY), $query);
        $this->assertEquals(['tags' => [$late->id], 'sort' => 'tag', 'page' => 2], $query);
        $this->assertCount(1, $this->get($page->nextPageUrl())->assertOk()->viewData('newss'));

        $sorted = $this->get('/news?sort=tag')->viewData('newss');
        $this->assertSame('Andere', $sorted->first()->title);
        $this->assertSame('Ohne', $this->get('/news?sort=tag&page=2')->viewData('newss')->last()->title);
    }

    public function test_history_trainings_and_qualifications_can_be_filtered()
    {
        $tag = $this->makeTag('Kurs');
        foreach ([[$tag], []] as $tags) {
            $suffix = $tags ? 'Mit' : 'Ohne';
            $this->makeTraining('Training' . $suffix, ...$tags);
            $this->makeQualification('Quali' . $suffix, ...$tags);
            $this->makeService('Dienst' . $suffix, ...$tags)->update(['date' => Carbon::yesterday()]);
        }

        $this->actingAs($this->member)->get("/training?tags[]=$tag->id")->assertOk()->assertSee('TrainingMit')->assertDontSee('TrainingOhne');
        $this->actingAs($this->admin)->get('/training?sort=tag')->assertOk()->assertSeeInOrder(['TrainingMit', 'TrainingOhne']);
        $this->get("/qualification?tags[]=$tag->id")->assertOk()->assertSee('QualiMit')->assertDontSee('QualiOhne');
        $this->get('/qualification?sort=tag')->assertOk()->assertSeeInOrder(['QualiMit', 'QualiOhne']);
        $this->get("/servicehistory?tags[]=$tag->id")->assertOk()->assertSee('DienstMit')->assertDontSee('DienstOhne');
        $this->get('/qualification/' . Qualification::first()->id . '/edit')->assertOk()->assertSee('Kurs');
        $this->post('/qualification', ['name' => 'Neu', 'short' => 'N', 'tags' => ['', $tag->id]])->assertRedirect();
        $this->assertSame(['Kurs'], $this->names(Qualification::where('name', 'Neu')->first()));
    }

    public function test_news_get_tags()
    {
        $tag = $this->makeTag('Info');
        $this->actingAs($this->admin)->get('/news/create')->assertOk()->assertSee('Info');
        $this->post('/news', ['title' => 'Neu', 'content' => 'x', 'tags' => ['', $tag->id]])->assertRedirect();
        $news = News::firstOrFail();
        $this->assertSame(['Info'], $this->names($news));
        $this->get("/news/$news->id/edit")->assertOk();
        $this->put("/news/$news->id", ['title' => 'Neu', 'content' => 'x', 'tags' => ['']])->assertRedirect();
        $this->assertSame([], $this->names($news));
    }

    public function test_tags_of_users_are_only_for_admins_of_the_client()
    {
        $tag = $this->makeInternalTag('Vorstand');
        $foreign = $this->makeInternalTag('Jugend', $this->other);
        //member of both clients, tagged in both
        $membership = new Client_user(['client_id' => $this->other->id, 'user_id' => $this->member->id]);
        $membership->approved = true;
        $membership->save();
        $membership->syncTags([$foreign->id]);
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $url = '/user/' . $this->member->id;
        $form = $this->userForm($this->member, ['tags' => ['', $tag->id]]);

        $this->actingAs($this->admin)->get("$url/edit")->assertOk()->assertSee('Vorstand')->assertDontSee('Jugend');
        $this->put($url, $form)->assertRedirect();
        $this->assertSame(['Vorstand'], $this->names($this->membership($this->member)));
        $this->assertSame(['Jugend'], $this->names($membership));

        $this->get('/user')->assertOk()->assertSee('<span class="label tag bg-teal">Vorstand</span>', false)->assertDontSee('Jugend');
        $this->assertSame([$this->member->id], $this->get("/user?tags[]=$tag->id")->viewData('users')->pluck('id')->all());
        $this->actingAs($this->foreignAdmin)->get('/user')->assertOk()->assertSee('Jugend')->assertDontSee('Vorstand');

        //neither the member itself nor a superadmin who is not admin of the client
        $this->actingAs($this->member)->get($url)->assertOk()->assertDontSee('Vorstand');
        $this->put($url, $form)->assertStatus(402);
        $this->put($url, $this->userForm($this->member))->assertRedirect();
        $this->actingAs($superadmin);
        foreach (["$url/edit", '/user', "/user?tags[]=$tag->id", '/superadmin/user', $url] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Vorstand');
        }
        $this->put($url, $form)->assertStatus(402);
        $this->assertSame(['Vorstand'], $this->names($this->membership($this->member)));
    }

    public function test_internal_tags_are_invisible_for_non_admins()
    {
        $internal = $this->makeInternalTag('Geheim');
        $public = $this->makeTag('Offen');
        foreach ([[$internal, $public], [$public], []] as $i => $tags) {
            $this->makeService('Dienst' . $i, ...$tags);
            $this->makeTraining('Training' . $i, ...$tags);
            $this->makeNews('News' . $i, ...$tags);
            $this->makeQualification('Quali' . $i, ...$tags);
        }
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $editor = $this->makeTrainingEditor();
        $lists = ['/service' => 'services', '/training' => 'trainings', '/news' => 'newss'];

        foreach ([$this->member, $editor, $superadmin] as $user) {
            $this->actingAs($user);
            foreach ($lists as $url => $name) {
                $this->get($url)->assertOk()->assertSee('Offen')->assertDontSee('Geheim');
                $this->assertCount(3, $this->get("$url?tags[]=$internal->id")->assertDontSee('Geheim')->viewData($name));
                $this->assertCount(2, $this->get("$url?tags[]=$internal->id&tags[]=$public->id")->viewData($name));
            }
        }
        $training = Training::where('title', 'Training0')->first();
        $this->actingAs($editor)->get('/training/create')->assertOk()->assertSee('Offen')->assertDontSee('Geheim');
        $this->get("/training/$training->id/edit")->assertOk()->assertDontSee('Geheim')->assertDontSee('value="' . $internal->id . '" class="bg-', false);

        $this->actingAs($this->admin);
        foreach ($lists + ['/qualification' => 'qualifications'] as $url => $name) {
            $this->get($url)->assertOk()->assertSee('<span class="label tag bg-teal">Geheim</span>', false);
            $this->assertCount(1, $this->get("$url?tags[]=$internal->id")->viewData($name));
        }
        $this->get('/service/create')->assertOk()->assertSee('Geheim');
    }

    public function test_sorting_does_not_reveal_internal_tags()
    {
        $this->makeNews('Zuerst', $this->makeInternalTag('Geheim'));
        News::query()->update(['created_at' => Carbon::yesterday()]);
        $this->makeNews('Danach');

        $this->actingAs($this->member)->get('/news?sort=tag')->assertSeeInOrder(['Danach', 'Zuerst']);
        $this->actingAs($this->admin)->get('/news?sort=tag')->assertSeeInOrder(['Zuerst', 'Danach']);
    }

    public function test_training_editor_keeps_internal_tags_when_saving()
    {
        $internal = $this->makeInternalTag('Geheim');
        $public = $this->makeTag('Offen');
        $training = $this->makeTraining('Fortbildung', $internal, $public);
        $url = "/training/$training->id";
        $this->actingAs($this->makeTrainingEditor());

        $this->put($url, $this->trainingForm(['tags' => ['']]))->assertRedirect();
        $this->assertSame(['Geheim'], $this->names($training));
        $this->put($url, $this->trainingForm(['tags' => ['', $public->id]]))->assertRedirect();
        $this->assertSame(['Geheim', 'Offen'], $this->names($training));
        $this->put($url, $this->trainingForm(['tags' => ['', $internal->id]]))->assertStatus(402);
        $this->post('/training', $this->trainingForm(['tags' => ['', $internal->id]]))->assertStatus(402);
        $this->assertSame(['Geheim', 'Offen'], $this->names($training));

        $this->actingAs($this->admin)->put($url, $this->trainingForm(['tags' => ['', $public->id]]))->assertRedirect();
        $this->assertSame(['Offen'], $this->names($training));
    }

    public function test_users_see_their_own_tags_except_internal_ones()
    {
        $internal = $this->makeInternalTag('Vorstand');
        $public = $this->makeTag('Anwärter');
        $url = '/user/' . $this->member->id;

        $this->actingAs($this->admin)->get("$url/edit")->assertOk()->assertSee('Vorstand')->assertSee('Anwärter');
        $this->put($url, $this->userForm($this->member, ['tags' => ['', $internal->id, $public->id]]))->assertRedirect();
        $this->assertSame(['Anwärter', 'Vorstand'], $this->names($this->membership($this->member)));
        $this->get('/user')->assertOk()->assertSee('Vorstand')->assertSee('Anwärter');

        $label = '<span class="label tag bg-teal">Anwärter</span>';
        $this->actingAs($this->member)->get($url)->assertOk()->assertSee('Deine Tags:')->assertSee($label, false)->assertDontSee('Vorstand');
        //users do not change their tags
        $this->put($url, $this->userForm($this->member, ['tags' => ['']]))->assertStatus(402);
        $this->put($url, $this->userForm($this->member))->assertRedirect();
        $this->assertSame(['Anwärter', 'Vorstand'], $this->names($this->membership($this->member)));

        //other members see nothing of it
        $other = $this->makeMember($this->client);
        $this->actingAs($other);
        foreach (['/home', '/service', '/user/' . $other->id, $url] as $page) {
            $this->get($page)->assertDontSee($label, false)->assertDontSee('Vorstand');
        }
        $this->get('/user/' . $other->id)->assertOk()->assertDontSee('Deine Tags:');
    }

    public function test_own_tags_are_those_of_the_current_client()
    {
        $membership = new Client_user(['client_id' => $this->other->id, 'user_id' => $this->member->id]);
        $membership->approved = true;
        $membership->save();
        $membership->syncTags([$this->makeTag('Jugend', $this->other)->id]);

        $this->actingAs($this->member)->get('/user/' . $this->member->id)->assertOk()->assertDontSee('Jugend');
        $this->member->update(['currentclient_id' => $this->other->id]);
        $this->actingAs($this->member->fresh())->get('/user/' . $this->member->id)->assertOk()->assertSee('Jugend');
    }

    public function test_internal_can_be_switched()
    {
        $tag = $this->makeInternalTag('Vorstand');
        $checked = '/<input[^>]*type="checkbox"[^>]*name="internal"[^>]*checked/';
        $this->actingAs($this->admin);
        $this->assertMatchesRegularExpression($checked, $this->get("/tag/$tag->id/edit")->getContent());

        $this->put("/tag/$tag->id", ['name' => 'Vorstand', 'color' => 'bg-red', 'internal' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($tag->fresh()->internal);
        $this->assertDoesNotMatchRegularExpression($checked, $this->get("/tag/$tag->id/edit")->getContent());
        $this->post('/tag', ['name' => 'Neu', 'color' => 'bg-red', 'internal' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Tag::where('name', 'Neu')->first()->internal);

        //after an error the box can still be switched off
        $this->post('/tag', ['name' => 'Neu', 'color' => 'bg-red', 'internal' => 1])->assertSessionHasErrors('name');
        $this->get('/tag/create')->assertOk()->assertSee('<input type="hidden" name="internal" value="0">', false);
        $this->get('/user/' . $this->member->id . '/edit')->assertOk()->assertSee('Neu (intern)');
    }

    public function test_deleted_objects_leave_no_orphans()
    {
        $tag = $this->makeTag('Tag');
        $service = $this->makeService('Dienst', $tag);
        $training = $this->makeTraining('Fortbildung', $tag);
        $news = $this->makeNews('Nachricht', $tag);
        $qualification = $this->makeQualification('Quali', $tag);
        $kept = $this->makeService('Bleibt', $tag);

        $this->actingAs($this->admin);
        $this->delete("/service/$service->id")->assertRedirect();
        $this->get("/training/$training->id/delete")->assertRedirect();
        $this->get("/news/$news->id/delete")->assertRedirect();
        $this->delete("/qualification/$qualification->id")->assertRedirect();

        $this->assertEquals([['service', $kept->id]], DB::table('taggables')->get()->map(function ($row) {
            return [$row->taggable_type, $row->taggable_id];
        })->all());
    }

    public function test_removed_and_deleted_users_leave_no_orphans()
    {
        $tag = $this->makeTag('Tag');
        $second = $this->makeMember($this->client);
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $this->membership($this->member)->syncTags([$tag->id]);
        $this->membership($second)->syncTags([$tag->id]);

        $this->actingAs($this->admin)->delete('/client/' . $this->client->id . '/removeuser/' . $this->member->id)->assertRedirect();
        $this->assertSame(1, DB::table('taggables')->count());

        //the database deletes the services finalized by a user together with the user
        $service = $this->makeService('Abgeschlossen', $tag);
        $service->finalized_by = $second->id;
        $service->save();
        $this->actingAs($superadmin)->delete("/user/$second->id")->assertRedirect();
        $this->assertNull($service->fresh());
        $this->assertSame(0, DB::table('taggables')->count());
    }

    public function test_deleted_client_leaves_no_tags()
    {
        $tag = $this->makeTag('Tag');
        $this->makeService('Dienst', $tag);
        $this->membership($this->member)->syncTags([$tag->id]);
        $superadmin = $this->makeMember($this->other, false, ['role' => 'admin']);
        User::where('currentclient_id', $this->client->id)->update(['currentclient_id' => null]);

        $this->actingAs($superadmin)->delete('/client/' . $this->client->id)->assertRedirect();
        $this->assertSame([0, 0], [Tag::count(), DB::table('taggables')->count()]);
    }

    public function test_names_are_escaped()
    {
        $tag = $this->makeTag('<b>"fett"</b>');
        $this->makeService('Dienst', $tag);
        $this->actingAs($this->admin);

        foreach (['/service', $this->tagList(), '/service/create', "/tag/$tag->id/edit"] as $page) {
            $this->get($page)->assertOk()->assertSee('<b>"fett"</b>')->assertDontSee('<b>"fett"', false);
        }
    }

    public function test_number_of_queries_does_not_grow_with_the_list()
    {
        $tag = $this->makeTag('Tag');
        $lists = ['/service', '/training', '/news', '/qualification', '/user', $this->tagList()];
        $create = function () use ($tag) {
            $this->makeService('Dienst', $tag);
            $this->makeTraining('Fortbildung', $tag);
            $this->makeNews('Nachricht', $tag);
            $this->makeQualification('Quali', $tag);
            $this->membership($this->makeMember($this->client))->syncTags([$tag->id]);
        };
        $count = function ($url) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get($url)->assertOk();

            return count(array_filter(DB::getQueryLog(), function ($query) {
                return str_contains($query['query'], '`tags`');
            }));
        };

        $create();
        $this->actingAs($this->admin);
        $before = array_map($count, $lists);
        $create();
        $create();
        $this->assertSame($before, array_map($count, $lists));
    }
}
