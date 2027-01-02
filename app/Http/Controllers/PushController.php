<?php

namespace App\Http\Controllers;

use App\Push;
use App\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The own devices for push notifications, called by public/js/push.js. */
class PushController extends Controller
{
    public function store(Request $request)
    {
        abort_if(!Push::enabled(), 404);

        $input = $request->validate([
            'endpoint' => ['bail', 'required', 'string', 'max:1024', 'regex:' . PushSubscription::ENDPOINT],
            //65 and 16 bytes as base64url
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}=?$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}(==)?$/D'],
        ]);
        PushSubscription::register(Auth::user(), $input['endpoint'], $input['keys']['p256dh'], $input['keys']['auth']);

        return response()->json(['active' => true]);
    }

    /** Does this device get the notifications of the user who is logged in? */
    public function check(Request $request)
    {
        $subscription = $this->ownSubscription($request)->first();
        $subscription?->rememberInBrowser();

        return response()->json(['active' => $subscription !== null]);
    }

    public function destroy(Request $request)
    {
        $this->ownSubscription($request)->delete();

        return response()->json(['active' => false]);
    }

    private function ownSubscription(Request $request)
    {
        return Auth::user()->pushSubscriptions()->where('endpoint', $request->validate(['endpoint' => 'required|string|max:1024'])['endpoint']);
    }

    /** Target of a notification: changes to its client if the user is an active member there, and only leads to the known pages. */
    public function open($client, $type)
    {
        abort_if(!isset(Push::PAGES[$type]), 404);

        $user = Auth::user();
        if (!$user->activeClients()->where('clients.id', $client)->exists()) {
            return redirect()->route('service.index')->with('errormessage', 'Du hast keinen Zugriff auf die Gliederung dieser Benachrichtigung.');
        }
        if ($user->currentclient_id != $client) {
            $user->currentclient_id = $client;
            $user->save();
        }

        return redirect()->route(Push::PAGES[$type]);
    }
}
