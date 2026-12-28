<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only reads the session. A list loads many pictures at once: saving would overwrite changes made by another
 * request in the meantime, and "back" would lead to a picture. Not for routes that
 * change the session (login, forms, messages): the changes would be lost.
 */
class StartReadOnlySession extends StartSession
{
    protected function storeCurrentUrl(Request $request, $session)
    {
    }

    protected function addCookieToResponse(Response $response, Session $session)
    {
    }

    protected function saveSession($request)
    {
    }
}
