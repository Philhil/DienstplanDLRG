<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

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
        if(!Auth::user()->isAdmin() || !Auth::user()->currentclient()->module_assistant) {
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

        Auth::user()->revokeMcpConnections($id);

        return redirect()->route('assistant.index')->with('successmessage', 'Verbindung wurde getrennt.');
    }
}
