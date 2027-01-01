<?php

namespace Tests\Feature;

use App\Client_user;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

class ChangeClientTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    public function test_message_if_the_user_is_not_approved()
    {
        $own = $this->makeClient('Eigene Gliederung');
        $other = $this->makeClient('Andere Gliederung');
        $user = $this->makeMember($own);
        Client_user::create(['client_id' => $other->id, 'user_id' => $user->id]);

        $this->actingAs($user)->from('/service')->followingRedirects()->get('/changeclient/' . $other->id)
            ->assertSee('Dein User ist für Andere Gliederung noch nicht freigegeben');
        $this->assertEquals($own->id, $user->fresh()->currentclient_id);

        $this->get('/changeclient/0')->assertSessionHas('errormessage', 'Dein User ist für diese Gliederung noch nicht freigegeben');
    }
}
