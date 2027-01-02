<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use DatabaseTransactions, UsesClients;

    private function applicant(array $attributes)
    {
        \Validator::extend('captcha', fn () => true);

        return $attributes + ['name' => 'Neu', 'first_name' => 'Nora', 'email' => 'nora@example.com', 'password' => 'geheim-1234',
            'captcha' => 'x', 'zip' => 'spamprevention', 'street' => ''];
    }

    public function test_first_step_shows_all_clients_sorted_and_none_is_chosen()
    {
        $this->makeClient('Zell');
        $client = $this->makeClient('Ahorn');

        foreach (['/register', '/register?client=0', '/register?client=abc', '/register?client[]=' . $client->id] as $url) {
            $page = $this->get($url)->assertOk()->assertViewIs('auth.register-client')->assertSeeInOrder(['Ahorn', 'Zell']);
            $this->assertDoesNotMatchRegularExpression('/<input[^>]*\schecked/', $page->getContent());
        }
    }

    public function test_second_step_names_the_client_and_registers_there()
    {
        Mail::fake();
        $this->makeClient('Ahorn');
        $client = $this->makeClient('Zell');
        $this->get('/register?client=' . $client->id)->assertOk()->assertViewIs('auth.register')->assertSee('Zell')->assertDontSee('Ahorn');

        $this->post('/register', $this->applicant(['client' => $client->id]))->assertRedirect(route('auth.success'));
        $this->get(route('auth.success'))->assertOk()->assertSee('Zell');
        $user = User::where('email', 'nora@example.com')->firstOrFail();
        $this->assertEquals($client->id, $user->currentclient_id);
        $this->assertDatabaseHas('client_user', ['client_id' => $client->id, 'user_id' => $user->id, 'approved' => 0, 'isAdmin' => 0]);
    }

    public function test_mistakes_lead_back_to_the_right_step()
    {
        $client = $this->makeClient('Zell');
        $this->post('/register', $this->applicant(['client' => $client->id, 'password' => 'kurz']))
            ->assertRedirect('/register?client=' . $client->id)->assertSessionHasErrors(['password' => 'Das Passwort braucht mindestens 8 Zeichen.']);
        $this->get('/register?client=' . $client->id)->assertSee('nora@example.com')->assertDontSee('kurz');

        foreach ([0, [$client->id], null] as $wrong) {
            $this->post('/register', $this->applicant(['client' => $wrong]))
                ->assertRedirect('/register')->assertSessionHasErrors(['client' => 'Bitte wähle deine Gliederung aus.']);
        }
        $this->assertFalse(User::where('email', 'nora@example.com')->exists());
    }

    public function test_admins_get_the_invite_link_of_their_own_client()
    {
        $client = $this->makeClient('Zell');
        $link = url('/register?client=' . $client->id);

        $this->actingAs($this->makeMember($client, true))->get('/user')->assertOk()->assertSee('value="' . $link . '"', false);
        $superadmin = $this->makeMember($client, true, ['role' => 'admin']);
        $this->actingAs($superadmin)->get('/superadmin/user')->assertOk()->assertDontSee('Helfer einladen'); //all clients, so no link fits
    }
}
