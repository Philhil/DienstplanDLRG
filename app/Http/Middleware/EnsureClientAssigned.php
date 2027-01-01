<?php

namespace App\Http\Middleware;
use Illuminate\Support\Facades\Auth;

use Closure;
use Illuminate\Support\Facades\Response;

class EnsureClientAssigned
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        //Blocked while still logged in, also with the cookie that remembers the login
        if (!Auth::user()->approved) {
            Auth::logout();
            $request->session()->invalidate();

            //Scripts would take the login page for a success
            abort_if($request->expectsJson(), 401);

            return redirect('login')->withErrors(['email' => 'Dein Account ist nicht freigeschaltet.']);
        }

        //If user has a currentclient with not assignment anymore or no client assignment at all
        if(empty(Auth::user()->currentclient()))
        {
            if (empty($client)) {
                $user = Auth::user();
                $client = $user->approvedClients()->first();

                if (empty($client)) {
                    $data = array('message', "Kein Client zugeordnet");
                    return Response::view('errors.noclient', $data, 404);
                }

                $user->currentclient_id = $client->id;
                $user->save();
            }
        }

        return $next($request);
    }
}
