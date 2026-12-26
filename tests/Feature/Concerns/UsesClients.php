<?php

namespace Tests\Feature\Concerns;

use App\Client;
use App\Client_user;
use App\User;

/** Clients and members without demo data; demo mode, which forbids changes, is off. */
trait UsesClients
{
    private $demo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->demo = $_SERVER['IS_DEMO'] ?? null;
        $_SERVER['IS_DEMO'] = 'false';
    }

    protected function tearDown(): void
    {
        if ($this->demo === null) {
            unset($_SERVER['IS_DEMO']);
        } else {
            $_SERVER['IS_DEMO'] = $this->demo;
        }
        parent::tearDown();
    }

    protected function makeClient($name)
    {
        return Client::create([
            'name' => $name, 'seasonStart' => '2000-01-01', 'isMailinglistCommunication' => false,
            'weeklyServiceviewEmail' => false, 'mailSenderName' => 'Dienstplan', 'mailReplyAddress' => 'dienstplan@example.com',
        ]);
    }

    protected function makeMember(Client $client, $isAdmin = false, array $attributes = [])
    {
        $user = User::factory()->create($attributes + ['currentclient_id' => $client->id]);
        $clientUser = Client_user::create(['client_id' => $client->id, 'user_id' => $user->id, 'isAdmin' => $isAdmin]);
        $clientUser->approved = true;
        $clientUser->save();

        return $user;
    }
}
