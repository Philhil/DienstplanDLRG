<?php

namespace Tests\Feature;

use App\Client_user;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesServices;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** Names are typed in by anybody. Inside a script, "\x3c" would become "<" again and turn a name into HTML. */
class NamesAsPlainTextTest extends TestCase
{
    use RefreshDatabase, UsesClients, MakesServices;

    private const NAME = '\x3cimg src=x onerror=alert(1)\x3e';

    private function assertHarmlessInScripts($url)
    {
        $html = $this->followingRedirects()->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('onerror=alert(1)', $html);

        preg_match_all('#<script\b[^>]*>(.*?)</script>#s', $html, $scripts);
        $this->assertDoesNotMatchRegularExpression('/(?<!\\\\)\\\\x3c/', implode("\n", $scripts[1]), $url);
    }

    public function test_names_stay_text_inside_scripts()
    {
        $client = $this->makeClient(self::NAME);
        $client->module_training = true;
        $client->module_statistic = true;
        $client->save();
        $other = $this->makeClient('Andere ' . self::NAME);
        $admin = $this->makeMember($client, true, ['first_name' => self::NAME]);
        $applicant = User::factory()->create(['first_name' => self::NAME, 'approved' => false, 'currentclient_id' => $client->id]);
        Client_user::create(['client_id' => $client->id, 'user_id' => $applicant->id]);
        Client_user::create(['client_id' => $other->id, 'user_id' => $admin->id]);

        $service = $this->makeService($client);
        $position = $this->makePosition($service, $this->makeQualification($client, 'Wachgänger'));

        $this->actingAs($admin)->from('/service');
        foreach (['/user/approve/' . $applicant->id, '/changeclient/' . $other->id, '/service/create', '/training/create', '/training', '/client/' . $client->id . '/edit', '/position/' . $position->id . '/position_user'] as $url) {
            $this->assertHarmlessInScripts($url);
        }
    }
}
