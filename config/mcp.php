<?php

return [

    /*
     * MCP server, lets admins create services with an AI assistant (see docs/mcp.md).
     * If it is off, there are no MCP and no OAuth routes. After a change run route:cache again, if you use it.
     */
    'enabled' => env('MCP_ENABLED', false),

    /* The assistant gets a new access token by itself. The connection ends if it is not used for refresh_token_days. */
    'access_token_minutes' => 60,
    'refresh_token_days' => 30,

    /* Applications may only register with these redirect domains (comma separated in .env). */
    'redirect_domains' => array_values(array_filter(array_map('trim', explode(',',
        env('MCP_REDIRECT_DOMAINS', 'https://claude.ai,https://claude.com,http://localhost')
    )))),

    /* Custom schemes like "cursor" for desktop applications, none are allowed. */
    'custom_schemes' => [],

    /* The app is no client of other MCP servers. */
    'clients' => [],

];
