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
            'date' => Carbon::tomorrow()->setTime(9, 0)->format('Y-m-d\TH:i'),
            'dateEnd' => Carbon::tomorrow()->setTime(17, 0)->format('Y-m-d\TH:i'),
            'hastoauthorize' => 1, 'comment' => 'Neu', 'location' => '',
            'qualification' => [$qualification->id], 'user' => ['null'],
            'position_comment' => [''], 'position_required' => [0], 'service_focal' => [0],
        ];
    }

    private function trainingForm(array $data = [])
    {
        return $data + ['date' => Carbon::tomorrow()->format('Y-m-d\TH:i'), 'title' => 'Neu'];
    }

    private function userForm(User $user, array $data = [])
    {
        return $data + ['name' => $user->name, 'first_name' => $user->first_name, 'email' => $user->email];
    }

    private function names($object)
    {
        return $object->tags()->pluck('name')->all();
    }

    private function joinOther(User $user, Tag ...$tags)
    {
        $membership = new Client_user(['client_id' => $this->other->id, 'user_id' => $user->id]);
        $membership->approved = true;
        $membership->save();
        $membership->syncTags(collect($tags)->pluck('id')->all());

        return $membership;
    }

    public function test_only_admins_of_the_client_manage_tags()
    {
        $tag = $this->makeTag('Bestand');
        $data = ['name' => 'Neu', 'color' => 'bg-red'];
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);

        foreach ([$this->makeTrainingEditor(), $superadmin] as $user) {
            $this->actingAs($user)->get('/tag/create')->assertStatus(402);
            $this->post('/tag', $data)->assertStatus(402);
        }
        foreach ([$this->member, $superadmin, $this->foreignAdmin] as $user) {
            $this->actingAs($user)->get("/tag/$tag->id/edit")->assertStatus(402);
            $this->put("/tag/$tag->id", $data)->assertStatus(402);
            $this->delete("/tag/$tag->id")->assertStatus(402);
        }
        $this->assertSame(['Bestand'], Tag::pluck('name')->all());

        //the list is on the page of the client, a superadmin sees the page without it
        $this->actingAs($superadmin)->get('/client/' . $this->client->id)->assertOk()->assertDontSee('Mit Tags können');
        $this->actingAs($this->foreignAdmin)->get('/client/' . $this->other->id)->assertOk()->assertSee('Mit Tags können')->assertDontSee('Bestand');
        $this->actingAs($this->admin)->get('/tag')->assertRedirect($this->tagList());

        $this->post('/tag', $data + ['client_id' => $this->other->id])->assertRedirect($this->tagList());
        $new = Tag::where('name', 'Neu')->firstOrFail();
        $this->assertEquals($this->client->id, $new->client_id);
        $this->put("/tag/$new->id", ['name' => 'Anders', 'color' => 'bg-blue', 'sortorder' => 7])->assertRedirect($this->tagList());
        $this->assertSame(['Anders', 'bg-blue', 7], array_values($new->fresh()->only('name', 'color', 'sortorder')));
    }

    public function test_input_of_a_tag_is_checked()
    {
        $tag = $this->makeInternalTag('Doppelt');
        $this->makeTag('Woanders', $this->other);
        $this->actingAs($this->admin);

        foreach (['name' => 'Doppelt', 'color' => '"><script>', 'sortorder' => -1] as $field => $wrong) {
            $this->post('/tag', [$field => $wrong] + ['name' => 'Bunt', 'color' => 'bg-red'])->assertSessionHasErrors($field);
        }
        $this->post('/tag', ['name' => 'Woanders', 'color' => 'bg-red', 'internal' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Tag::where(['name' => 'Woanders', 'client_id' => $this->client->id])->first()->internal);

        //without the hidden field "internal" could not be switched off
        $this->get("/tag/$tag->id/edit")->assertOk()->assertSee('<input type="hidden" name="internal" value="0">', false);
        $this->put("/tag/$tag->id", ['name' => 'Doppelt', 'color' => 'bg-red', 'internal' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($tag->fresh()->internal);
    }

    public function test_service_on_several_dates_gets_the_tags_everywhere()
    {
        $tags = [$this->makeTag('Eins'), $this->makeTag('Zwei')];
        $this->actingAs($this->admin)->post('/service', $this->serviceForm([
            'tags' => ['', $tags[0]->id, $tags[1]->id],
            'calendar_dates' => [Carbon::today()->addDays(8)->format('Y-m-d'), Carbon::today()->addDays(15)->format('Y-m-d')],
        ]))->assertRedirect();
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

        $this->post('/news', ['title' => 'Neu', 'content' => 'x', 'tags' => ['', $tag->id]])->assertRedirect();
        $news = News::firstOrFail();
        $this->assertSame(['Alt'], $this->names($news));
        $this->put("/news/$news->id", ['title' => 'Neu', 'content' => 'x', 'tags' => ['']])->assertRedirect();
        $this->assertSame([], $this->names($news));

        $this->post('/qualification', ['name' => 'Neu', 'short' => 'N', 'tags' => ['', $tag->id]])->assertRedirect();
        $this->assertSame(['Alt'], $this->names(Qualification::where('name', 'Neu')->first()));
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

    public function test_training_editor_sets_public_tags_of_trainings_only()
    {
        $internal = $this->makeInternalTag('Geheim');
        $public = $this->makeTag('Offen');
        $training = $this->makeTraining('Fortbildung', $internal);
        $service = $this->makeService('Dienst');
        $tags = ['tags' => ['', $public->id]];
        $url = "/training/$training->id";
        $this->actingAs($this->makeTrainingEditor());

        $this->get("$url/edit")->assertOk()->assertSee('Offen')->assertDontSee('Geheim')->assertDontSee('value="' . $internal->id . '" class="bg-', false);
        $this->put($url, $this->trainingForm($tags))->assertRedirect();
        $this->assertSame(['Geheim', 'Offen'], $this->names($training)); //the hidden one is kept
        $this->put($url, $this->trainingForm(['tags' => ['', $internal->id]]))->assertStatus(402);
        $this->post('/training', $this->trainingForm($tags))->assertRedirect();
        $this->assertSame(['Offen'], $this->names(Training::latest('id')->first()));
        $this->put("/service/$service->id", $this->serviceForm($tags))->assertStatus(402);
        $this->actingAs($this->member)->put($url, $this->trainingForm(['tags' => ['']]))->assertStatus(402);
        $this->assertSame([], $this->names($service));

        $this->actingAs($this->admin)->put($url, $this->trainingForm($tags))->assertRedirect();
        $this->assertSame(['Offen'], $this->names($training));
    }

    public function test_services_are_filtered_by_any_of_the_tags()
    {
        $red = $this->makeTag('Wache');
        $blue = $this->makeTag('Boot');
        $this->makeService('NurWache', $red);
        $this->makeService('NurBoot', $blue);
        $this->makeService('Ohne');
        $foreign = $this->makeTag('Fremd', $this->other);

        foreach ([$this->member, $this->admin] as $user) {
            $this->actingAs($user)->get("/service?tags[]=$red->id")->assertOk()->assertSee('<span class="label tag bg-teal">Wache</span>', false)
                ->assertSee('NurWache')->assertDontSee('NurBoot')->assertDontSee('Ohne');
            $this->get("/service?tags[]=$red->id&tags[]=$blue->id")->assertSee('NurWache')->assertSee('NurBoot')->assertDontSee('Ohne');
        }
        $this->get("/service?tags[]=$foreign->id&tags[][]=x&tags[]=y")->assertOk()->assertSee('Ohne')->assertDontSee('Fremd');
    }

    public function test_filter_is_remembered_for_each_user_and_list()
    {
        $watch = $this->makeTag('SanDienst');
        $course = $this->makeTag('Kurs');
        $this->makeService('MitSan', $watch);
        $this->makeService('MitKurs', $course);
        $this->makeTraining('LehrgangSan', $watch);
        $this->makeTraining('LehrgangKurs', $course);

        $this->actingAs($this->member)->get("/service?filter=1&tags[]=$watch->id")->assertRedirect('/service');
        $this->get("/training?filter=1&tags[]=$course->id&sort=tag")->assertRedirect('/training?sort=tag');
        $this->get("/service?tags[]=$course->id")->assertSee('MitKurs')->assertDontSee('MitSan'); //a plain link is not remembered
        $this->get('/service')->assertSee('Gefiltert nach')->assertSee('MitSan')->assertDontSee('MitKurs');
        $this->get('/service?filter=1')->assertRedirect('/service'); //resetting one list keeps the other one
        $this->get('/service')->assertSee('MitKurs')->assertDontSee('Gefiltert nach');
        $this->get('/training')->assertSee('LehrgangKurs')->assertDontSee('LehrgangSan');
        $this->actingAs($this->admin)->get('/training')->assertSee('LehrgangSan');
    }

    public function test_remembered_filter_never_hides_services_without_a_reason()
    {
        $tag = $this->makeTag('SanDienst');
        $this->makeService('Ohne');
        $this->joinOther($this->member);
        $this->actingAs($this->member)->get("/service?filter=1&tags[]=$tag->id");
        $this->get('/service')->assertDontSee('Ohne')->assertSee('Aktuell keine Dienste mit diesen Tags');

        //the filter of another client is independent
        $this->member->update(['currentclient_id' => $this->other->id]);
        $this->assertSame([], $this->get('/service')->viewData('filterTags'));
        $this->get('/service?filter=1');
        $this->member->update(['currentclient_id' => $this->client->id]);
        $this->assertSame([$tag->id], $this->get('/service')->viewData('filterTags'));

        $tag->update(['internal' => true]);
        $this->get('/service')->assertSee('Ohne')->assertDontSee('SanDienst');
        $tag->delete();
        $this->assertSame(0, DB::table('user_filter_tags')->count());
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

    public function test_other_lists_can_be_filtered_and_sorted()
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
    }

    public function test_tags_of_users_are_only_for_admins_of_the_client()
    {
        $tag = $this->makeInternalTag('Vorstand');
        $membership = $this->joinOther($this->member, $this->makeInternalTag('Jugend', $this->other)); //tagged in both clients
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $url = '/user/' . $this->member->id;
        $form = $this->userForm($this->member, ['tags' => ['', $tag->id]]);

        $this->actingAs($this->admin)->get("$url/edit")->assertOk()->assertSee('Vorstand (intern)')->assertDontSee('Jugend');
        $this->put($url, $form)->assertRedirect();
        $this->assertSame(['Vorstand'], $this->names($this->membership($this->member)));
        $this->assertSame(['Jugend'], $this->names($membership));
        $list = $this->get("/user?tags[]=$tag->id")->assertSee('<span class="label tag bg-teal">Vorstand</span>', false)->assertDontSee('Jugend');
        $this->assertSame([$this->member->id], $list->viewData('users')->pluck('id')->all());

        //not a superadmin who is not admin of the client
        $this->actingAs($superadmin);
        foreach (["$url/edit", "/user?tags[]=$tag->id", '/superadmin/user', $url] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Vorstand');
        }
        $this->put($url, $form)->assertStatus(402);
        $this->assertSame(['Vorstand'], $this->names($this->membership($this->member)));
    }

    public function test_users_see_their_own_tags_except_internal_ones()
    {
        $this->membership($this->member)->tags()->attach([$this->makeInternalTag('Vorstand')->id, $this->makeTag('Anwärter')->id]);
        $this->joinOther($this->member, $this->makeTag('Jugend', $this->other));
        $url = '/user/' . $this->member->id;
        $label = '<span class="label tag bg-teal">Anwärter</span>';

        $this->actingAs($this->member)->get($url)->assertOk()->assertSee('Deine Tags:')->assertSee($label, false)
            ->assertDontSee('Vorstand')->assertDontSee('Jugend');
        $this->member->update(['currentclient_id' => $this->other->id]);
        $this->get($url)->assertOk()->assertSee('Jugend')->assertDontSee('Anwärter');
        $this->member->update(['currentclient_id' => $this->client->id]);
        //users do not change their tags
        $this->put($url, $this->userForm($this->member, ['tags' => ['']]))->assertStatus(402);
        $this->put($url, $this->userForm($this->member))->assertRedirect();
        $this->assertSame(['Anwärter', 'Vorstand'], $this->names($this->membership($this->member)));

        //other members see nothing of it
        $this->actingAs($this->makeMember($this->client));
        foreach (['/service', $url] as $page) {
            $this->get($page)->assertDontSee($label, false)->assertDontSee('Vorstand')->assertDontSee('Deine Tags:');
        }
    }

    public function test_internal_tags_are_invisible_for_non_admins()
    {
        $internal = $this->makeInternalTag('Geheim');
        $public = $this->makeTag('Offen');
        foreach ([[$internal, $public], [$public], []] as $i => $tags) {
            $this->makeService('Dienst' . $i, ...$tags);
            $this->makeTraining('Training' . $i, ...$tags);
            $this->makeNews('News' . $i, ...$tags);
        }
        $superadmin = $this->makeMember($this->client, false, ['role' => 'admin']);
        $lists = ['/service' => 'services', '/training' => 'trainings', '/news' => 'newss'];

        //the filter must not reveal them either
        $check = function (User $user, array $lists) use ($internal, $public) {
            $this->actingAs($user);
            foreach ($lists as $url => $name) {
                $all = $this->get("$url?tags[]=$internal->id")->assertOk()->assertSee('Offen')->assertDontSee('Geheim');
                $this->assertCount(3, $all->viewData($name));
            }
            $this->assertCount(2, $this->get("$url?tags[]=$internal->id&tags[]=$public->id")->viewData($name));
        };
        $check($this->member, $lists);
        $check($this->makeTrainingEditor(), ['/training' => 'trainings']);
        $check($superadmin, ['/service' => 'services']);

        $this->actingAs($this->admin);
        foreach ($lists as $url => $name) {
            $page = $this->get("$url?tags[]=$internal->id")->assertOk()->assertSee('<span class="label tag bg-teal">Geheim</span>', false);
            $this->assertCount(1, $page->viewData($name));
        }
    }

    public function test_sorting_does_not_reveal_internal_tags()
    {
        $this->makeNews('Zuerst', $this->makeInternalTag('Geheim'));
        News::query()->update(['created_at' => Carbon::yesterday()]);
        $this->makeNews('Danach');

        $this->actingAs($this->member)->get('/news?sort=tag')->assertSeeInOrder(['Danach', 'Zuerst']);
        $this->actingAs($this->admin)->get('/news?sort=tag')->assertSeeInOrder(['Zuerst', 'Danach']);
    }

    public function test_deletions_leave_no_orphans()
    {
        $tag = $this->makeTag('Weg');
        $kept = $this->makeTag('Bleibt');
        $service = $this->makeService('Dienst', $tag, $kept);
        $training = $this->makeTraining('Fortbildung', $kept);
        $news = $this->makeNews('Nachricht', $tag, $kept);
        $qualification = $this->makeQualification('Quali', $kept);
        $second = $this->makeMember($this->client);
        $this->membership($this->member)->syncTags([$kept->id]);
        $this->membership($second)->syncTags([$kept->id]);
        //the database deletes the services finalized by a user together with the user
        $finalized = $this->makeService('Abgeschlossen', $kept);
        $finalized->forceFill(['finalized_by' => $second->id])->save();
        $last = $this->makeService('Letzter', $kept);

        $this->actingAs($this->admin)->get($this->tagList())->assertOk()->assertSee('bei 2 Einträgen verwendet');
        $this->delete("/tag/$tag->id")->assertRedirect($this->tagList());
        $this->assertSame(['Bleibt'], $this->names($service));
        $this->delete("/service/$service->id")->assertRedirect();
        $this->get("/training/$training->id/delete")->assertRedirect();
        $this->get("/news/$news->id/delete")->assertRedirect();
        $this->delete("/qualification/$qualification->id")->assertRedirect();
        $this->assertSame(4, DB::table('taggables')->count());
        $this->delete('/client/' . $this->client->id . '/removeuser/' . $this->member->id)->assertRedirect();
        $this->assertSame(3, DB::table('taggables')->count());

        $superadmin = $this->makeMember($this->other, false, ['role' => 'admin']);
        $this->actingAs($superadmin)->delete("/user/$second->id")->assertRedirect();
        $this->assertEquals([['service', $last->id]], DB::table('taggables')->get()->map(fn ($row) => [$row->taggable_type, $row->taggable_id])->all());

        User::where('currentclient_id', $this->client->id)->update(['currentclient_id' => null]);
        $this->delete('/client/' . $this->client->id)->assertRedirect();
        $this->assertSame([0, 0], [Tag::count(), DB::table('taggables')->count()]);
    }

    public function test_names_are_escaped()
    {
        $tag = $this->makeTag('<b>"fett"</b>');
        $this->makeService('Dienst', $tag);
        $this->actingAs($this->admin);

        foreach ([$this->tagList(), "/tag/$tag->id/edit", '/service'] as $page) {
            $html = $this->get($page)->assertOk()->assertSee('<b>"fett"</b>')->assertDontSee('<b>"fett"', false)->getContent();
        }
        //the script of the selection inserts the value of data-content as HTML
        preg_match('/data-content="([^"]*)"/', $html, $match);
        $this->assertSame('<span class="tag-dot bg-teal"></span>&lt;b&gt;&quot;fett&quot;&lt;/b&gt;', html_entity_decode($match[1]));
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
        $this->assertSame($before, array_map($count, $lists));
    }
}
