<?php

namespace App\Http\Middleware;

use Closure;

class EnsureMcpEnabled
{
    /**
     * Without the switch the routes are not registered. This also closes them if they come from an old route cache.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        abort_unless(config('mcp.enabled'), 404);

        return $next($request);
    }
}
