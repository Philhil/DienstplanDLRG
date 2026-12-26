<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Passport;

/** Help for admins to connect an AI assistant (MCP server) and the list of their connections. */
class AssistantController extends Controller
{
    /**
     * Display the help and the own connections.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        //the access token expires soon, the connection lives as long as it can be refreshed
        $connections = Auth::user()->tokens()->where('revoked', false)
            ->where(function ($query) {
                $query->where('expires_at', '>', now())
                    ->orWhereHas('refreshToken', function ($query) {
                        $query->where('revoked', false)->where('expires_at', '>', now());
                    });
            })
            ->with('client')->latest()->get()->unique('client_id');

        return view('mcp.index', compact('connections'));
    }

    /**
     * Revoke an own connection.
     *
     * @param  string  $id  client_id of the application
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $own = ['user_id' => Auth::id(), 'client_id' => $id];
        Passport::authCode()->newQuery()->where($own)->update(['revoked' => true]);
        Passport::refreshToken()->newQuery()
            ->whereIn('access_token_id', Passport::token()->newQuery()->where($own)->select('id'))->update(['revoked' => true]);
        Passport::token()->newQuery()->where($own)->update(['revoked' => true]);

        return redirect()->route('assistant.index')->with('successmessage', 'Verbindung wurde getrennt.');
    }
}
