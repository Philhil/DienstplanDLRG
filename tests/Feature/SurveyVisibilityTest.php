<?php

namespace Tests\Feature;

use App\Survey;
use App\Survey_user;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class SurveyVisibilityTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    /** Shown on the first page after the login. */
    private const REMINDER = 'offene Abfrage: <b>Sommer</b>';

    private $qualification;
    private $qualified;
    private $other;

    /** A survey for one qualification from 1 to 10 June 2030, created in the form by an admin. */
    private function prepare()
    {
        $this->travelTo('2030-05-31 12:00:00');
        $client = $this->makeClient('A');
        $client->forceFill(['module_survey' => true])->save();
        $this->qualification = $this->makeQualification($client, 'WF');
        [$this->qualified, $this->other] = [$this->makeMember($client), $this->makeMember($client)];
        $this->qualify($this->qualified, $this->qualification);
        $this->actingAs($this->makeMember($client, true))->post('/survey', ['title' => 'Sommer', 'content' => 'Wer kommt?', 'mandatory' => 1,
            'dateStart' => $this->formDate('2030-06-01 00:00'), 'dateEnd' => $this->formDate('2030-06-10 23:59'), 'qualification_id' => $this->qualification->id])->assertRedirect('/survey');
        $this->assertDatabaseHas('surveys', ['client_id' => $client->id, 'title' => 'Sommer', 'content' => 'Wer kommt?', 'mandatory' => 1, 'passwordConfirmationRequired' => 0,
            'dateStart' => '2030-06-01 00:00:00', 'dateEnd' => '2030-06-10 23:59:00', 'qualification_id' => $this->qualification->id]);

        return Survey::firstOrFail();
    }

    private function assertShown($isShown, $user, Survey $survey)
    {
        $page = $this->actingAs($user)->get('/service')->assertOk();
        $isShown ? $page->assertSee(self::REMINDER, false) : $page->assertDontSee(self::REMINDER, false);
        $this->get('/survey/' . $survey->id)->assertStatus($isShown ? 200 : 402);
    }

    public function test_only_in_the_period_and_with_the_qualification()
    {
        $survey = $this->prepare();
        $this->assertShown(false, $this->qualified, $survey);
        $this->travelTo('2030-06-05 12:00:00');
        $this->assertShown(true, $this->qualified, $survey);
        $this->assertShown(false, $this->other, $survey);
        $this->travelTo('2030-06-11 12:00:00');
        $this->assertShown(false, $this->qualified, $survey);
    }

    public function test_reminder_after_login()
    {
        $survey = $this->prepare();
        $this->travelTo('2030-06-05 12:00:00');
        auth()->logout();
        $this->followingRedirects()->post('/login', ['email' => $this->qualified->email, 'password' => 'password'])->assertOk()->assertSee(self::REMINDER, false);

        //postponed until tomorrow, then answered
        $this->get('/survey/postpone/' . $survey->id);
        $this->get('/service')->assertDontSee(self::REMINDER, false);
        $this->travelTo('2030-06-06 12:00:00');
        $this->get('/service')->assertSee(self::REMINDER, false);
        $this->post('/survey/vote/' . $survey->id, ['submit' => 'accept']);
        $this->get('/service')->assertDontSee(self::REMINDER, false);
        $this->assertSame(1, Survey_user::where('user_id', $this->qualified->id)->count());
    }
}
