<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Position;
use App\Qualification;
use App\Tag;
use App\Training;
use App\Training_user;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Past trainings for admins and training editors of the current client. */
class TrainingHistoryTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private $client;
    private $admin;
    private $member;

    private function prepare()
    {
        $this->client = $this->makeClient('A');
        $this->client->update(['module_training' => true]);
        $this->admin = $this->makeMember($this->client, true);
        $this->member = $this->makeMember($this->client, false, ['name' => 'Teilnehmerin']);
    }

    private function training($title, $date, ?Client $client = null, $participant = null)
    {
        $client = $client ?? $this->client;
        $training = Training::create(['title' => $title, 'client_id' => $client->id, 'content' => '', 'date' => $date, 'location' => 'Lehrsaal']);
        $qualification = new Qualification(['name' => 'Sprechfunker', 'short' => 'X', 'isservicedefault' => true, 'defaultcount' => 1, 'defaultrequiredasposition' => true]);
        $qualification->client_id = $client->id;
        $qualification->save();
        $position = new Position();
        $position->forceFill(['training_id' => $training->id, 'qualification_id' => $qualification->id, 'requiredposition' => true])->save();
        if ($participant) {
            Training_user::create(['training_id' => $training->id, 'user_id' => $participant->id, 'position_id' => $position->id]);
        }

        return $training;
    }

    public function test_shows_only_past_trainings_of_the_client_newest_first()
    {
        $this->prepare();
        $this->training('Kurs-alt', Carbon::now()->subYear(), null, $this->member);
        $this->training('Kurs-neu', Carbon::now()->subHour());
        $this->training('Kurs-morgen', Carbon::tomorrow());
        $this->training('Kurs-fremd', Carbon::now()->subYear(), $this->makeClient('B'));

        $this->actingAs($this->admin)->get('/traininghistory')->assertOk()
            ->assertSeeInOrder(['Kurs-neu', 'Teilnehmer: 0', 'niemand', 'Kurs-alt', 'Lehrsaal', 'Teilnehmer: 1', 'Sprechfunker', 'Teilnehmerin'])
            ->assertDontSee('Kurs-morgen')->assertDontSee('Kurs-fremd');
    }

    public function test_only_for_admins_and_training_editors_with_the_module()
    {
        $this->prepare();
        $this->get('/traininghistory')->assertRedirect('/login');
        $this->actingAs($this->member)->get('/traininghistory')->assertStatus(402);
        $this->get('/service')->assertDontSee('Fortbildung Historie');

        Client_user::where('user_id', $this->member->id)->update(['isTrainingEditor' => true]);
        foreach ([$this->member, $this->admin] as $user) {
            $this->actingAs($user)->get('/traininghistory')->assertOk()->assertSee('Noch keine vergangenen Fortbildungen');
            $this->get('/service')->assertSee('Fortbildung Historie');
        }

        $this->client->update(['module_training' => false]);
        $this->actingAs($this->admin->fresh())->get('/traininghistory')->assertStatus(402);
        $this->get('/service')->assertDontSee('Fortbildung Historie');
    }

    public function test_tag_filter_paging_and_queries()
    {
        $this->prepare();
        $tag = new Tag(['name' => 'Funk', 'color' => 'bg-teal', 'sortorder' => 0]);
        $tag->client_id = $this->client->id;
        $tag->save();
        $create = function ($number) use ($tag) {
            for ($i = 0; $i < $number; $i++) {
                $this->training('Kurs-mit', Carbon::yesterday(), null, $this->member)->syncTags([$tag->id]);
            }
        };
        $create(1);
        $this->training('Kurs-ohne', Carbon::yesterday());
        $url = '/traininghistory?tags[]=' . $tag->id;

        $this->actingAs($this->admin)->get($url); //what is only loaded once
        DB::enableQueryLog();
        $this->get($url)->assertOk()->assertSee('Kurs-mit')->assertDontSee('Kurs-ohne');
        $queries = count(DB::getQueryLog());
        $create(30);
        DB::flushQueryLog();
        $page = $this->get($url)->assertOk()->viewData('trainings');
        $this->assertCount($queries, DB::getQueryLog());
        $this->assertSame([30, 31], [$page->count(), $page->total()]);
        $this->assertCount(1, $this->get($page->nextPageUrl())->assertOk()->assertDontSee('Kurs-ohne')->viewData('trainings'));
    }
}
