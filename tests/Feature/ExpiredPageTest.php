<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Issue #158: the web app on phones has no reload button, an error page must not be a dead end. */
class ExpiredPageTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    const MESSAGE = 'Die Seite war abgelaufen. Bitte versuche es noch einmal.';

    protected function setUp(): void
    {
        parent::setUp();
        //the token is not checked while testing
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_expired_login_leads_back_to_the_form()
    {
        $this->post('/login', ['email' => 'mia@example.com', 'password' => 'geheim-1234', '_token' => 'alt'])
            ->assertRedirect('/login')->assertSessionHasErrors(['email' => self::MESSAGE])->assertSessionMissing('_old_input.password');
        $this->get('/login')->assertOk()->assertSee(self::MESSAGE)->assertSee('mia@example.com');
    }

    public function test_login_with_the_new_token_works()
    {
        $user = User::factory()->create(['approved' => true, 'password' => bcrypt('geheim-1234')]);
        $data = ['email' => $user->email, 'password' => 'geheim-1234'];
        $this->post('/login', $data)->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', $data + ['_token' => session()->token()])->assertRedirect('/service');
        $this->assertAuthenticatedAs($user);
    }

    /** Browsers send this header with HTTPS, then an expired token does no harm. */
    public function test_expired_login_from_the_own_site_works()
    {
        $user = User::factory()->create(['approved' => true, 'password' => bcrypt('geheim-1234')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'geheim-1234', '_token' => 'alt'], ['Sec-Fetch-Site' => 'same-origin'])
            ->assertRedirect('/service');
        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_form_of_a_logged_in_user_keeps_the_input()
    {
        $user = $this->makeMember($this->makeClient('A'), true);
        $this->actingAs($user)->from('/news/create')->post('/news', ['title' => 'Mein Titel', 'content' => 'x'])->assertRedirect('/news/create');
        $this->assertDatabaseMissing('newss', ['title' => 'Mein Titel']);
        $this->get('/news/create')->assertOk()->assertSee('Mein Titel')->assertSee(self::MESSAGE . ' Prüfe dabei deine Eingaben.');
    }

    public function test_maintenance_page_can_be_rendered_in_advance()
    {
        (new \Illuminate\Foundation\Exceptions\RegisterErrorViewPaths)(); //as artisan down does
        $this->assertStringContainsString('gerade gewartet', view('errors::503')->render());
    }

    public function test_expired_form_after_the_session_ended_leads_to_the_login()
    {
        $this->from('/news/create')->post('/news', ['title' => 'x'])->assertRedirect('/login');
    }

    public function test_scripts_still_get_the_status()
    {
        $this->postJson('/login', [])->assertStatus(419);
    }

    public function test_error_pages_have_a_way_out()
    {
        $this->get('/gibt-es-nicht')->assertNotFound()->assertSee('Diese Seite gibt es nicht')->assertSee('Zur Startseite');
        $member = $this->makeMember($this->makeClient('A'));
        $this->actingAs($member)->get('/news/create')->assertStatus(402)->assertSee('keine Berechtigung')->assertSee('Zur Startseite');
    }
}
