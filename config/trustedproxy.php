<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma separated IP addresses or networks of the reverse proxies that
    | terminate TLS in front of the application. Use "*" to trust every
    | direct caller. By default no proxy is trusted.
    |
    */

    'proxies' => env('TRUSTED_PROXIES', []),

];
