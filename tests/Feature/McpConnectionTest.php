<?php

namespace Tests\Feature;

use App\Client;
use App\Client_user;
use App\Qualification;
use App\Service;
use App\User;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Feature\Concerns\EnablesMcp;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The way of an assistant from the registration to the first call, as claude.ai does it. */
class McpConnectionTest extends TestCase
{
    use RefreshDatabase, UsesClients, EnablesMcp;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private $verifier;

    /** With the same password as all users of the factory: a test may change the user without signing out. */
    private function admin()
    {
        return $this->makeMember($this->makeClient('Gliederung A'), true);
    }

    private function register($redirect = self::REDIRECT)
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]]);
    }

    private function authorizeUrl($clientId)
    {
        $this->verifier = Str::random(64);

        return '/oauth/authorize?' . http_build_query([
            'client_id' => $clientId,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
            'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'scope' => 'mcp:use', 'state' => 'abc',
        ]);
    }

    private function token($clientId, array $parameters)
    {
        return $this->post('/oauth/token', $parameters + ['client_id' => $clientId]);
    }

    /** @return array access_token and refresh_token of a user who is logged in */
    private function connect(User $user, $clientId)
    {
        $page = $this->actingAs($user, 'web')->get($this->authorizeUrl($clientId))->assertOk();
        $location = $this->post('/oauth/authorize', ['auth_token' => $page->viewData('authToken')])->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $this->token($clientId, [
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'redirect_uri' => self::REDIRECT, 'code_verifier' => $this->verifier,
        ])->assertOk()->json();
    }

    private function callTool($token, $tool, array $arguments = [])
    {
        //every request of the assistant comes without session
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->flushSession();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]],
            $token ? ['Authorization' => 'Bearer ' . $token] : []);
    }

    public function test_whole_way_from_registration_to_service()
    {
        $admin = $this->admin();
        $qualification = new Qualification(['name' => 'Schwimmer', 'short' => 'S', 'isservicedefault' => false]);
        $qualification->client_id = $admin->currentclient_id;
        $qualification->save();

        //the assistant finds the login by itself
        $header = $this->callTool(null, 'list_services')->assertUnauthorized()->headers->get('WWW-Authenticate');
        $this->assertStringContainsString('resource_metadata="' . url('/.well-known/oauth-protected-resource/mcp') . '"', $header);
        $this->post('/mcp')->assertUnauthorized();
        $this->get('/.well-known/oauth-protected-resource/mcp')->assertOk()->assertJson(['resource' => url('/mcp')]);
        $this->get('/.well-known/oauth-authorization-server')->assertOk()->assertJson([
            'authorization_endpoint' => url('/oauth/authorize'), 'token_endpoint' => url('/oauth/token'), 'registration_endpoint' => url('/oauth/register'),
        ]);

        $clientId = $this->register()->assertCreated()->json('client_id');

        //login of the app, then back to the consent page
        $url = $this->authorizeUrl($clientId);
        $this->get($url)->assertRedirect('/login');
        $this->post('/login', ['email' => $admin->email, 'password' => 'falsch'])->assertRedirect('/login');
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect($url);
        $page = $this->get($url)->assertOk()->assertViewIs('mcp.authorize')
            ->assertSee('möchte auf den Dienstplan zugreifen')->assertSee('Gliederung A')->assertSee('claude.ai')
            ->assertHeader('X-Frame-Options', 'DENY');

        $location = $this->post('/oauth/authorize', ['auth_token' => $page->viewData('authToken')])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT . '?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('abc', $query['state']);

        $parameters = ['grant_type' => 'authorization_code', 'code' => $query['code'], 'redirect_uri' => self::REDIRECT];
        $this->token($clientId, $parameters + ['code_verifier' => Str::random(64)])->assertStatus(400);
        $token = $this->token($clientId, $parameters + ['code_verifier' => $this->verifier])->assertOk()->json();
        $this->assertEqualsWithDelta(3600, $token['expires_in'], 5);

        $this->callTool($token['access_token'], 'create_service', [
            'dry_run' => false, 'date' => Carbon::tomorrow()->format('Y-m-d 10:00'), 'positions' => [['qualification_id' => $qualification->id, 'count' => 3]],
        ])->assertOk()->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.client', 'Gliederung A');
        $this->assertSame(3, Service::sole()->openpositions()->count());

        //withdrawn rights count at once
        Client_user::where('user_id', $admin->id)->update(['isAdmin' => false]);
        $this->callTool($token['access_token'], 'list_services')->assertJsonPath('result.isError', true)->assertHeader('X-RateLimit-Limit', 60);
        $this->callTool('wrong', 'list_services')->assertUnauthorized();
    }

    public function test_tokens_expire_and_can_be_refreshed()
    {
        Passport::tokensExpireIn(CarbonInterval::seconds(3)); //the check of the token uses the real time, travel() does not help
        $clientId = $this->register()->json('client_id');
        $token = $this->connect($this->admin(), $clientId);

        sleep(4);
        $this->callTool($token['access_token'], 'list_services')->assertUnauthorized();

        $refresh = ['grant_type' => 'refresh_token', 'refresh_token' => $token['refresh_token']];
        $new = $this->token($clientId, $refresh)->assertOk()->json();
        $this->callTool($new['access_token'], 'list_services')->assertOk()->assertJsonPath('result.isError', false);
        $this->token($clientId, $refresh)->assertStatus(400); //only once

        $this->assertEqualsWithDelta(30 * 24, now()->diffInHours(Passport::refreshToken()->where('revoked', false)->sole()->expires_at), 1);
    }

    public function test_only_allowed_redirect_domains()
    {
        foreach ([self::REDIRECT, 'https://chatgpt.com/connector/oauth/abc', 'http://127.0.0.1:1234/callback'] as $redirect) {
            $this->register($redirect)->assertCreated();
        }
        foreach (['https://evil.example/callback', 'https://claude.ai/share/x', 'https://chatgpt.com/share/x', 'https://claude.ai/api/mcp/%2e%2e/x', 'cursor://callback/x'] as $redirect) {
            $this->register($redirect)->assertStatus(400);
        }
    }

    public function test_only_admins_can_connect()
    {
        $clientId = $this->register()->json('client_id');
        $url = $this->authorizeUrl($clientId);
        $member = $this->makeMember($this->makeClient('B'));

        $this->actingAs($member, 'web')->get($url)->assertForbidden()->assertViewIs('mcp.denied');
        $this->actingAs($member, 'web')->post('/oauth/authorize', ['auth_token' => 'x'])->assertForbidden();

        //rights withdrawn while the consent page is open
        $admin = $this->admin();
        $page = $this->actingAs($admin, 'web')->get($url)->assertOk();
        Client_user::where('user_id', $admin->id)->update(['isAdmin' => false]);
        $this->post('/oauth/authorize', ['auth_token' => $page->viewData('authToken')])->assertForbidden();
        $this->assertSame(0, Passport::authCode()->count());
    }

    public function test_switch_of_the_client()
    {
        $admin = $this->admin();
        $clientId = $this->register()->json('client_id');
        $token = $this->connect($admin, $clientId)['access_token'];
        $this->callTool($token, 'list_services')->assertJsonPath('result.isError', false);
        $this->actingAs($admin, 'web')->get('/user/' . $admin->id)->assertSee('KI-Assistent verbinden');

        $superadmin = $this->makeMember($this->makeClient('B'), false, ['role' => 'admin']);
        $this->actingAs($superadmin, 'web')->post('/client/module', ['client_id' => $admin->currentclient_id, 'module' => 'module_assistant', 'state' => 'false'])->assertOk();

        $this->callTool($token, 'list_services')->assertJsonPath('result.isError', true);
        $this->actingAs($admin, 'web')->get('/user/' . $admin->id)->assertOk()->assertDontSee('KI-Assistent verbinden');
        $this->actingAs($admin, 'web')->get($this->authorizeUrl($clientId))->assertForbidden();
    }

    public function test_warning_in_the_demo()
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'web');
        $urls = ['/user/' . $admin->id, $this->authorizeUrl($this->register()->json('client_id'))];
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertDontSee('Das Passwort ist öffentlich');
        }
        $this->get('/datenschutz')->assertOk()->assertSee('KI-Assistenten der Administratoren');
        $_SERVER['IS_DEMO'] = 'true'; //set back by UsesClients
        foreach ($urls as $url) {
            $this->get($url)->assertOk()->assertSee('Das Passwort ist öffentlich');
        }
    }

    public function test_deny()
    {
        $page = $this->actingAs($this->admin(), 'web')->get($this->authorizeUrl($this->register()->json('client_id')));
        $location = $this->delete('/oauth/authorize', ['auth_token' => $page->viewData('authToken')])->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('error=access_denied', $location);
        $this->assertSame(0, Passport::authCode()->count());
    }

    public function test_admin_sees_and_revokes_only_own_connections()
    {
        $admin = $this->admin();
        $other = $this->makeMember(Client::find($admin->currentclient_id), true);
        $clientId = $this->register()->json('client_id');
        $token = $this->connect($admin, $clientId);
        $otherToken = $this->connect($other, $clientId);

        $this->travel(2)->hours(); //the access token has expired, the connection still exists
        $page = $this->actingAs($admin, 'web')->get('/user/' . $admin->id)->assertOk()->assertSee(url('/mcp'))->assertSee('Trennen');
        $this->assertSame([$admin->id], $page->viewData('assistantConnections')->pluck('user_id')->all());
        $this->get('/service')->assertOk()->assertDontSee('KI-Assistent'); //not in the menu
        $this->get('/user/' . $other->id)->assertOk()->assertDontSee('KI-Assistent verbinden'); //only in the own profile

        $this->delete('/assistant/' . $clientId)->assertRedirect('/user/' . $admin->id . '#ki-assistent');
        $this->assertCount(0, $this->get('/user/' . $admin->id)->viewData('assistantConnections'));
        $this->token($clientId, ['grant_type' => 'refresh_token', 'refresh_token' => $token['refresh_token']])->assertStatus(400);
        $this->token($clientId, ['grant_type' => 'refresh_token', 'refresh_token' => $otherToken['refresh_token']])->assertOk();

        $this->travelBack();
        $this->callTool($token['access_token'], 'list_services')->assertUnauthorized();

        $member = $this->makeMember($this->makeClient('B'));
        $this->actingAs($member, 'web')->get('/user/' . $member->id)->assertOk()->assertDontSee('KI-Assistent verbinden');
        $this->actingAs($member, 'web')->delete('/assistant/' . $clientId)->assertStatus(402);
    }

    public function test_consent_is_asked_every_time()
    {
        $admin = $this->admin();
        $clientId = $this->register()->json('client_id');
        $this->connect($admin, $clientId);

        foreach (['', '&prompt=none'] as $prompt) {
            $this->actingAs($admin, 'web')->get($this->authorizeUrl($clientId) . $prompt)->assertOk()->assertViewIs('mcp.authorize');
        }
        $this->assertSame(1, Passport::authCode()->count()); //only the one of connect()

        $this->get($this->authorizeUrl($clientId) . '&prompt=login')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_registration_is_throttled()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->register()->assertCreated();
        }
        $this->register()->assertStatus(429);
        $this->travel(61)->minutes();
        $this->register()->assertCreated();
    }

    public function test_old_clients_without_connection_are_deleted()
    {
        $connected = $this->register()->json('client_id');
        $this->connect($this->admin(), $connected);
        Passport::authCode()->newQuery()->delete();
        $waiting = $this->register()->json('client_id');
        Passport::authCode()->forceFill(['id' => 'code', 'user_id' => 1, 'client_id' => $waiting, 'revoked' => false, 'expires_at' => now()->addMinutes(10)])->save();
        $this->register(); //never used
        $this->travel(8)->days();
        $new = $this->register()->json('client_id');

        $this->artisan('mcp:purge-clients')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$connected, $waiting, $new], Passport::client()->pluck('id')->all());
    }

    public function test_switch_also_works_with_an_old_route_cache()
    {
        $admin = $this->admin();
        $token = $this->connect($admin, $this->register()->json('client_id'));
        $this->assertTrue($admin->canUseMcp());
        config(['mcp.enabled' => false]); //the routes still exist

        $this->assertFalse($admin->canUseMcp());
        $this->callTool($token['access_token'], 'list_services')->assertNotFound();
        $this->get('/mcp')->assertNotFound();
        $this->register()->assertNotFound();
        $this->token('x', [])->assertNotFound();
        $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
        $this->get('/.well-known/oauth-protected-resource/mcp')->assertNotFound();
        $this->actingAs($admin, 'web');
        $this->get($this->authorizeUrl('x'))->assertNotFound();
        $this->post('/oauth/authorize')->assertNotFound();
        $this->delete('/oauth/authorize')->assertNotFound();
        $this->get('/assistant')->assertNotFound();
        $this->delete('/assistant/x')->assertNotFound();
        $this->get('/service')->assertOk()->assertDontSee('KI-Assistent');
    }

    public function test_deleting_a_user_ends_the_connections()
    {
        $admin = $this->admin();
        $this->connect($admin, $this->register()->json('client_id'));
        $admin->delete();
        $this->assertSame([1, 0], [Passport::token()->count(), Passport::token()->where('revoked', false)->count()]);
        $this->assertSame(0, Passport::refreshToken()->where('revoked', false)->count());
    }

    public function test_password_reset_ends_only_own_connections()
    {
        $admin = $this->admin();
        $other = $this->makeMember(Client::find($admin->currentclient_id), true);
        $clientId = $this->register()->json('client_id');
        $token = $this->connect($admin, $clientId);
        $otherToken = $this->connect($other, $clientId);
        Auth::guard('web')->logout();

        $this->post('/password/reset', ['token' => Password::createToken($admin), 'email' => $admin->email,
            'password' => 'neues-pw-123', 'password_confirmation' => 'neues-pw-123'])->assertSessionHasNoErrors();

        $this->callTool($token['access_token'], 'list_services')->assertUnauthorized();
        $this->token($clientId, ['grant_type' => 'refresh_token', 'refresh_token' => $token['refresh_token']])->assertStatus(400);
        $this->callTool($otherToken['access_token'], 'list_services')->assertOk();
    }
}
