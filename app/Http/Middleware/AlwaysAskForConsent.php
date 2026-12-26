<?php

namespace App\Http\Middleware;

use Closure;

class AlwaysAskForConsent
{
    /**
     * Passport skips the consent page if the application already has a token of the user. Everybody can register an
     * application, so the user is asked every time, also if the application asks for no page (prompt=none).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $request->query->set('prompt', $request->query('prompt') === 'login' ? 'login consent' : 'consent');

        return $next($request);
    }
}
