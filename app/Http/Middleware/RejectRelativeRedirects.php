<?php

namespace App\Http\Middleware;

use Closure;

class RejectRelativeRedirects
{
    /**
     * The allowed prefixes are compared as text, with ".." an address could leave the allowed path.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        foreach ((array) $request->input('redirect_uris') as $uri) {
            if (is_string($uri) && str_contains(rawurldecode($uri), '..')) {
                return response()->json(['error' => 'invalid_redirect_uri', 'error_description' => 'The redirect address is not allowed.'], 400);
            }
        }

        return $next($request);
    }
}
