<?php

namespace Tests\Feature\Concerns;

use App\Client;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

/** The routes are only registered if the MCP server is enabled, so it has to be set before the app starts. */
trait EnablesMcp
{
    private static $keys;

    public function createApplication()
    {
        //not with an environment variable, the .env of an earlier test would win
        $app = require __DIR__ . '/../../../bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, fn ($app) => $app['config']->set('mcp.enabled', true));
        $app->make(Kernel::class)->bootstrap();
        Client::creating(fn ($client) => $client->module_assistant = true); //off by default

        if (!self::$keys) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export($key, $private);
            self::$keys = ['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']];
        }
        $app['config']->set(self::$keys);

        return $app;
    }
}
