<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\UsesClients;
use Tests\TestCase;

/** The MCP server is off by default. */
class McpDisabledTest extends TestCase
{
    use RefreshDatabase, UsesClients;

    public function test_no_routes_and_no_card_without_the_switch()
    {
        $routes = collect(Route::getRoutes()->getRoutes())->map->uri()
            ->filter(fn ($uri) => preg_match('/^(mcp|oauth|assistant|\.well-known)/', $uri));
        $this->assertSame([], $routes->values()->all());

        $admin = $this->makeMember($this->makeClient('A'), true);
        $this->assertFalse((bool) \App\Client::sole()->module_assistant); //off for new clients too
        foreach (['/mcp', '/oauth/authorize', '/assistant', '/.well-known/oauth-authorization-server'] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }
        $this->get('/datenschutz')->assertOk()->assertDontSee('KI-Assistent');
        $this->postJson('/mcp')->assertNotFound();
        $this->postJson('/oauth/register')->assertNotFound();
        $this->get('/user/' . $admin->id)->assertOk()->assertDontSee('KI-Assistent');
    }

    public function test_demo_client_follows_the_switch()
    {
        $_SERVER['IS_DEMO'] = 'true'; //set back by UsesClients
        foreach ([true, false] as $enabled) {
            config(['mcp.enabled' => $enabled]);
            $this->artisan('demo:createDemoClient')->assertExitCode(0);
            $this->assertSame($enabled, (bool) \App\Client::sole()->module_assistant);
        }
    }

    public function test_profile_works_if_the_route_cache_is_older_than_the_switch()
    {
        config(['mcp.enabled' => true]); //the routes do not exist
        $client = $this->makeClient('A');
        $client->forceFill(['module_assistant' => true])->save();
        $admin = $this->makeMember($client, true);
        $this->actingAs($admin)->get('/user/' . $admin->id)->assertOk()->assertDontSee('KI-Assistent');
    }
}
