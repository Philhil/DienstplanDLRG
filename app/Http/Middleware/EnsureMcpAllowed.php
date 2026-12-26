<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class EnsureMcpAllowed
{
    /**
     * Only admins can connect an assistant. Guests pass, they are sent to the login by the next step.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Auth::check() && !Auth::user()->canUseMcp()) {
            return response()->view('mcp.denied', [], 403);
        }

        return $next($request);
    }
}
