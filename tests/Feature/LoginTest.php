<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    private const WRONG = 'E-Mail-Adresse oder Passwort ist falsch.';

    private function user(array $attributes = [])
    {
        return $this->makeMember($this->makeClient('A'), false, $attributes + ['password' => bcrypt('richtig-123'), 'approved' => true]);
    }

    private function login($email, $password)
    {
        $response = $this->post('/login', ['email' => $email, 'password' => $password]);
        $errors = $response->baseResponse->getSession()->get('errors');
        $message = Auth::check() || !$errors ? null : $errors->first('email');
        $this->flushSession();

        return $message;
    }

    public function test_locked_after_five_wrong_logins()
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(self::WRONG, $this->login($user->email, 'falsch'));
        }
        $this->assertSame('Zu viele Versuche. Bitte warte 15 Minuten.', $this->login($user->email, 'richtig-123'));
        $this->assertSame('Zu viele Versuche. Bitte warte 15 Minuten.', $this->login(strtoupper($user->email), 'richtig-123'));
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->login($user->email, 'richtig-123');
        $this->assertAuthenticatedAs($user);
    }

    public function test_right_login_resets_the_counter()
    {
        $user = $this->user();
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $this->login($user->email, 'falsch');
            }
            $this->login($user->email, 'richtig-123');
            $this->assertAuthenticatedAs($user);
            Auth::logout();
        }
    }

    public function test_login_does_not_reveal_accounts()
    {
        $user = $this->user(['approved' => false]);
        $this->assertSame(self::WRONG, $this->login('unbekannt@example.com', 'falsch'));
        $this->assertSame(self::WRONG, $this->login($user->email, 'falsch'));
        $this->assertSame('Der Account wurde noch nicht freigeschaltet.', $this->login($user->email, 'richtig-123'));
        $this->assertGuest();
        for ($i = 0; $i < 4; $i++) {
            $this->login('unbekannt@example.com', 'falsch');
        }
        $this->assertStringStartsWith('Zu viele Versuche', $this->login('unbekannt@example.com', 'falsch'));
    }

    public function test_password_reset_does_not_reveal_accounts()
    {
        Notification::fake();
        $user = $this->user();
        $texts = [];
        foreach ([$user->email, $user->email, 'unbekannt@example.com'] as $email) {
            $texts[] = $this->post('/password/email', ['email' => $email])->assertSessionHasNoErrors()->baseResponse->getSession()->get('status');
        }
        $this->assertStringStartsWith('Wenn es zu dieser', $texts[0]);
        $this->assertCount(1, array_unique($texts));
        Notification::assertCount(1); //the second mail within a minute is not sent

        $new = ['token' => 'x', 'password' => 'neues-pw-123', 'password_confirmation' => 'neues-pw-123'];
        $errors = [];
        foreach ([$user->email, 'unbekannt@example.com'] as $email) {
            $errors[] = $this->post('/password/reset', $new + ['email' => $email])->baseResponse->getSession()->get('errors')->first('email');
        }
        $this->assertSame($errors[0], $errors[1]);

        $this->post('/password/reset', ['token' => Password::createToken($user), 'email' => $user->email] + $new)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_invisible_characters_do_not_bypass_the_lock()
    {
        $user = $this->user();
        for ($i = 1; $i <= 7; $i++) {
            $this->assertSame(self::WRONG, $this->login(str_replace('@', str_repeat("\u{200B}", $i) . '@', $user->email), 'richtig-123'));
        }
        $this->assertGuest();
    }

    public function test_link_of_the_reset_mail_fills_in_the_address()
    {
        $user = $this->user();
        $url = (new \Illuminate\Auth\Notifications\ResetPassword(Password::createToken($user)))->toMail($user)->actionUrl;
        $this->get($url)->assertOk()->assertSee('name="email" placeholder="Email" value="' . e($user->email) . '"', false);
    }

    public function test_the_reset_link_ignores_the_host_of_the_request()
    {
        Notification::fake();
        $user = $this->user();

        $this->post('http://fremd.example/password/email', ['email' => $user->email]);

        Notification::assertSentTo($user, \Illuminate\Auth\Notifications\ResetPassword::class,
            fn ($mail) => str_starts_with($mail->toMail($user)->actionUrl, config('app.url') . '/password/reset/'));
    }

    public function test_reset_does_not_log_in_an_unapproved_account()
    {
        $user = $this->user(['approved' => false]);
        $this->post('/password/reset', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'neues-pw-123', 'password_confirmation' => 'neues-pw-123'])->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('neues-pw-123', $user->fresh()->password));
    }

    public function test_address_of_another_user_cannot_be_taken()
    {
        $user = $this->user();
        $other = User::factory()->create();
        $this->actingAs($user)->put('/user/' . $user->id, ['email' => $other->email])->assertSessionHasErrors(['email' => 'Diese E-Mail-Adresse kann nicht verwendet werden.']);
        $this->actingAs($user)->put('/user/' . $user->id, ['email' => $user->email, 'first_name' => 'Neu'])->assertSessionHasNoErrors();
        $this->assertSame('Neu', $user->fresh()->first_name);
    }

    public function test_no_address_that_could_not_log_in()
    {
        \Validator::extend('captcha', fn () => true);
        $user = $this->user();
        $client = $this->makeClient('A');
        $message = 'Die E-Mail-Adresse darf keine Umlaute oder Sonderzeichen enthalten.';
        foreach (['müller@example.com', "mia\u{200B}x@example.com"] as $email) {
            $data = ['name' => 'Muster', 'first_name' => 'Mia', 'email' => $email, 'password' => 'geheim-1234', 'password_confirmation' => 'geheim-1234',
                'captcha' => 'x', 'zip' => 'spamprevention', 'street' => ''];
            $this->post('/register', $data + ['client' => [$client->id]])->assertSessionHasErrors(['email' => $message]);
            $this->post('/order/starter', $data + ['client_name' => 'Gliederung neu', 'client_billing' => 'kasse@example.dlrg.de', 'client_billing_address' => 'Weg 1'])
                ->assertSessionHasErrors(['email' => $message]);
        }
        $this->assertSame(1, User::count());

        $this->actingAs($user)->put('/user/' . $user->id, ['email' => 'müller@example.com'])
            ->assertSessionHasErrors(['email' => 'Diese E-Mail-Adresse kann nicht verwendet werden.']);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_blocking_or_a_new_password_ends_open_sessions()
    {
        foreach ([['approved' => false], ['password' => bcrypt('neu-12345')]] as $change) {
            $user = $this->user();
            $this->post('/login', ['email' => $user->email, 'password' => 'richtig-123']);
            $this->get('/service')->assertOk();

            User::whereKey($user->id)->update($change);
            Auth::forgetGuards();

            $this->get('/service')->assertRedirect('/login');
            $this->assertGuest();
            $this->flushSession();
        }

        $this->actingAs($this->user(['approved' => false]))->getJson('/service')->assertUnauthorized();
    }

    public function testLoginPagesShowTheAnimation()
    {
        foreach (['/login', '/register', '/password/reset'] as $page) {
            $this->get($page)->assertOk()->assertSee('/js/login-animation.js?v=', false);
        }
    }
}
