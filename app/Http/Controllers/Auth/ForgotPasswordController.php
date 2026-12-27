<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /** The mail is sent after the answer, so the time does not tell whether an address has an account. */
    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);
        $credentials = $this->credentials($request);
        dispatch(function () use ($credentials) {
            Password::broker()->sendResetLink($credentials);
        })->afterResponse();

        return $this->sendResetLinkResponse($request, Password::RESET_LINK_SENT);
    }

    /** The answer is always the same, so it does not tell whether an address has an account. */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return back()->with('status', 'Wenn es zu dieser E-Mail-Adresse einen Account gibt, haben wir dir einen Link zum Zurücksetzen geschickt.');
    }
}
