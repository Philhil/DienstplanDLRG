<?php

namespace App\Exceptions;

use Throwable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that should not be reported.
     *
     * @var array
     */
    protected $dontReport = [
        \Illuminate\Auth\AuthenticationException::class,
        \Illuminate\Auth\Access\AuthorizationException::class,
        \Symfony\Component\HttpKernel\Exception\HttpException::class,
        \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        \Illuminate\Session\TokenMismatchException::class,
        \Illuminate\Validation\ValidationException::class,
        \League\OAuth2\Server\Exception\OAuthServerException::class, //expired token of an assistant
    ];

    /**
     * Report or log an exception.
     *
     * This is a great spot to send exceptions to Sentry, Bugsnag, etc.
     *
     * @param  \Throwable  $exception
     * @return void
     */
    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    public function shouldReport(Throwable $exception)
    {
        parent::shouldReport($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $exception
     * @return \Illuminate\Http\Response
     */
    public function render($request, Throwable $exception)
    {
        if ($exception instanceof TokenMismatchException && !$request->expectsJson()) {
            return $this->expiredForm($request);
        }

        return parent::render($request, $exception);
    }

    /** The web app on phones has no reload button, so nobody may be left on an error page. */
    private function expiredForm($request)
    {
        $message = 'Die Seite war abgelaufen. Bitte versuche es noch einmal.';
        $route = $request->route();
        $needsLogin = Auth::guest() && in_array('auth', $route->gatherMiddleware());

        if ($needsLogin || $request->is('login')) {
            return redirect()->route('login')->withInput($request->only('email', 'remember'))->withErrors(['email' => $message]);
        }

        //lists in a form, e.g. the positions of a service, are not restored; files cannot be kept in the session
        $message .= ' Prüfe dabei deine Eingaben.';

        return back()->withInput(Arr::except($request->input(), ['_token', 'password', 'password_confirmation', 'captcha']))
            ->withErrors(['email' => $message])->with('errormessage', $message);
    }

    public function renderForConsole($output, Throwable $exception)
    {
        return parent::renderForConsole($output, $exception);
    }

    /**
     * Convert an authentication exception into an unauthenticated response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Auth\AuthenticationException  $exception
     * @return \Illuminate\Http\Response
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->expectsJson() || $request->is('mcp')) {
            return response()->json(['error' => 'Unauthenticated.'], 401);
        }

        return redirect()->guest(route('login'));
    }
}
