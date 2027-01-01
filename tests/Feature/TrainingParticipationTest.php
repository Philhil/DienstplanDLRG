<?php

namespace Tests\Feature;

use App\Mail\TrainingToMail;
use App\Training_user;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class TrainingParticipationTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private $client;
    private $qualification;
    private $member;

    /** It is noon on 15 June 2030. */
    private function prepare()
    {
        $this->travelTo('2030-06-15 12:00:00');
        $this->client = $this->makeClient('A');
        $this->client->forceFill(['module_training' => true, 'module_training_credit' => true])->save();
        $this->qualification = $this->makeQualification($this->client, 'WF');
        $this->member = $this->makeMember($this->client);
    }

    /** A position in a new training that counts the given points. */
    private function position($points)
    {
        $position = $this->makePosition($this->makeTraining($this->client), $this->qualification);
        $this->make(\App\Credit::class, ['position_id' => $position->id, 'qualification_id' => $this->qualification->id, 'points' => $points]);

        return $position;
    }

    /** Points of the member in the season 2030 as shown in the profile. */
    private function credits()
    {
        $credits = $this->actingAs($this->member)->get('/user/' . $this->member->id)->assertOk()->viewData('qualfication_credits');

        return $credits[2030][$this->qualification->id] ?? 0;
    }

    public function test_form_saves_positions_with_points()
    {
        $this->prepare();
        $foreign = $this->makeQualification($this->makeClient('B'), 'Fremd');
        $form = ['title' => 'Kurs', 'content' => '<p>Inhalt</p>', 'date' => $this->formDate('+1 day'), 'qualification' => [$this->qualification->id, $foreign->id, $this->qualification->id],
            'position_comment' => ['Praxis', null, null], 'credit' => ['2.5', '1', '']];
        $this->actingAs($this->makeMember($this->client, true))->post('/training', $form)->assertRedirect();

        $training = \App\Training::sole();
        $saved = fn () => $training->positions()->orderBy('id')->get()->map(fn ($position) => [$position->comment, (float) $position->getCredit->points])->all();
        $this->assertSame([['Praxis', 2.5], [null, 1.0]], $saved());

        //two old rows and a new one
        $this->put('/training/' . $training->id, ['position' => $training->positions()->orderBy('id')->pluck('id')->all(), 'qualification' => array_fill(0, 3, $this->qualification->id),
            'position_comment' => ['Theorie', null, 'Neu'], 'credit' => ['2', '1', '4']] + $form)->assertRedirect();
        $this->assertSame([['Theorie', 2.0], [null, 1.0], ['Neu', 4.0]], $saved());
    }

    public function test_subscribe_unsubscribe_and_credits()
    {
        $this->prepare();
        [$first, $second] = [$this->position(2), $this->position(1.5)];
        $this->actingAs($this->member)->post('/position/' . $first->id . '/subscribe')->assertSee('false');
        $this->assertSame(0, Training_user::count()); //qualification is missing

        $this->qualify($this->member, $this->qualification);
        foreach ([$first, $second] as $position) {
            $this->post('/position/' . $position->id . '/subscribe')->assertSuccessful();
        }
        $this->assertEquals([$first->id, $second->id], Training_user::where('user_id', $this->member->id)->orderBy('id')->pluck('position_id')->all());
        $this->assertEquals(0, $this->credits()); //not before the training

        $this->followingRedirects()->post('/position/' . $second->id . '/unsubscribe')->assertOk()->assertSee($second->id);
        $this->assertEquals([$first->id], Training_user::pluck('position_id')->all());
        $this->post('/position/' . $second->id . '/subscribe');

        $this->travelTo('2030-06-19 12:00:00');
        $this->assertEquals(3.5, $this->credits());
    }

    public function test_mail_is_sent_once_at_the_chosen_time()
    {
        $this->prepare();
        Mail::fake();
        $foreigner = $this->makeMember($this->makeClient('B'));
        $this->makeTraining($this->client); //without a mail
        $this->makeTraining($this->client, ['title' => 'Vorbei', 'date' => '2030-06-15 11:30:00', 'sendbydatetime' => '2030-06-15 11:00:00']);
        $training = $this->makeTraining($this->client, ['title' => 'Funkkurs', 'sendbydatetime' => '2030-06-15 13:00:00']);

        $this->artisan('SendTrainingInfo');
        Mail::assertNothingQueued();

        $this->travelTo('2030-06-15 13:01:00');
        $this->artisan('SendTrainingInfo');
        $this->artisan('SendTrainingInfo');
        Mail::assertQueuedCount(1);
        Mail::assertQueued(TrainingToMail::class, fn ($mail) => $mail->hasTo($this->member->email) && !$mail->hasTo($foreigner->email)
            && str_contains($mail->render(), '<h1>Funkkurs</h1>'));
        $this->assertSame('2030-06-15 13:01:00', $training->fresh()->sended);
    }
}
