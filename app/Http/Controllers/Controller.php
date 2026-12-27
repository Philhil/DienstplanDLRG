<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /** Rights are always those in the current client, so an id of another client must not be used with them. */
    protected function ensureCurrentClient($client_id)
    {
        if ($client_id != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }
    }
}
