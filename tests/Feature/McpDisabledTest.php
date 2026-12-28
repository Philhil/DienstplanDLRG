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

    public function test_no_routes_and_no_menu_without_the_switch()
    {
        $routes = collect(Route::getRoutes()->getRoutes())->map->uri()
            ->filter(fn ($uri) => preg_match('/^(mcp|oauth|assistant|\.well-known)/', $uri));
        $this->assertSame([], $routes->values()->all());

        $admin = $this->makeMember($this->makeClient('A'), true);
        $this->assertFalse((bool) \App\Client::sole()->module_assistant); //off for new clients too
        foreach (['/mcp', '/oauth/authorize', '/assistant', '/.well-known/oauth-authorization-server'] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }
        $this->postJson('/mcp')->assertNotFound();
        $this->postJson('/oauth/register')->assertNotFound();
        $this->get('/service')->assertOk()->assertDontSee('KI-Assistent');
    }

    public function test_never_on_in_the_demo()
    {
        $before = $_SERVER;
        $_SERVER['MCP_ENABLED'] = 'true';
        try {
            foreach (['true' => false, 'false' => true] as $demo => $enabled) {
                $_SERVER['IS_DEMO'] = $demo;
                $this->assertSame($enabled, (require config_path('mcp.php'))['enabled']);
            }
        } finally {
            $_SERVER = $before;
        }
    }

    public function test_menu_works_if_the_route_cache_is_older_than_the_switch()
    {
        config(['mcp.enabled' => true]); //the routes do not exist
        $client = $this->makeClient('A');
        $client->forceFill(['module_assistant' => true])->save();
        $this->actingAs($this->makeMember($client, true))->get('/service')->assertOk()->assertDontSee('KI-Assistent');
    }
}
