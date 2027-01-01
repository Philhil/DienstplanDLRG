<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;

/** Connections of an admin to AI assistants (MCP server). They are listed in the own profile. */
class AssistantController extends Controller
{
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

        return redirect()->to(route('user.show', Auth::id()) . '#ki-assistent')->with('successmessage', 'Verbindung wurde getrennt.');
    }
}
