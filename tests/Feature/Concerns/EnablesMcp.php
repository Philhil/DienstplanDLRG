<?php

namespace Tests\Feature\Concerns;

/** The routes are only registered if the MCP server is enabled, so it has to be set before the app starts. */
trait EnablesMcp
{
    private static $keys;

    public function createApplication()
    {
        $_SERVER['MCP_ENABLED'] = 'true';
        try {
            $app = parent::createApplication();
        } finally {
            unset($_SERVER['MCP_ENABLED']);
        }

        if (!self::$keys) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export($key, $private);
            self::$keys = ['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']];
        }
        $app['config']->set(self::$keys);

        return $app;
    }
}
