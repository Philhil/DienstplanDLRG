<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class ICalContentTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    public function test_feed_contains_exactly_the_own_services_and_trainings()
    {
        $client = $this->makeClient('A');
        $qualification = $this->makeQualification($client, 'WF');
        [$user, $other] = [$this->makeMember($client), $this->makeMember($client)];
        foreach (['Eigen' => $user, 'Anderer' => $other] as $name => $owner) {
            $this->makePosition($this->makeService($client, ['comment' => $name . ' Dienst']), $qualification, ['user_id' => $owner->id]);
            $wanted = $this->makePosition($this->makeService($client, ['comment' => $name . ' Bewerbung']), $qualification);
            $this->make(\App\PositionCandidature::class, ['user_id' => $owner->id, 'position_id' => $wanted->id]);
            $training = $this->makeTraining($client, ['content' => $name . ' Fortbildung']);
            $this->make(\App\Training_user::class, ['user_id' => $owner->id, 'training_id' => $training->id, 'position_id' => $this->makePosition($training, $qualification)->id]);
        }

        preg_match_all('/^DESCRIPTION:(.*?)\r?$/m', $this->get('/ical/' . $user->ical_token)->assertOk()->getContent(), $found);
        $this->assertSame(['Eigen Dienst', 'Eigen Bewerbung', 'Eigen Fortbildung'], $found[1]);
    }

    public function test_old_link_stops_working_after_a_new_token()
    {
        $client = $this->makeClient('A');
        $user = $this->makeMember($client);
        $old = $user->ical_token;
        $this->actingAs($this->makeMember($client, true))->post('/user/' . $user->id . '/revoke-ical-token')->assertForbidden();
        $this->get('/ical/' . $old)->assertOk();

        $this->actingAs($user)->post('/user/' . $user->id . '/revoke-ical-token')->assertRedirect('/user/' . $user->id);
        $this->get('/ical/' . $old)->assertNotFound();
        $this->get('/ical/' . $user->fresh()->ical_token)->assertOk();
    }
}
