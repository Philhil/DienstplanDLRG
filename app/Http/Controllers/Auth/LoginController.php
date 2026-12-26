<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/service';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /** After this many wrong logins an address is locked for some minutes (per IP address). */
    protected $maxAttempts = 5;
    protected $decayMinutes = 15;

    protected function validateLogin(Request $request)
    {
        $this->validate($request, [
            //the database ignores invisible characters, with them every login would get a new counter
            'email' => ['required', 'string', User::EMAIL_CHARACTERS],
            'password' => 'required|string',
        ], ['email.regex' => 'E-Mail-Adresse oder Passwort ist falsch.']);
    }

    public function login(Request $request)
    {
        $this->validateLogin($request);

        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);
            $minutes = (int) ceil($this->limiter()->availableIn($this->throttleKey($request)) / 60);

            return $this->loginFailed($request, 'Zu viele Versuche. Bitte warte ' . $minutes . ($minutes == 1 ? ' Minute.' : ' Minuten.'));
        }

        //only who knows the password learns that the account exists but is not approved
        $notApproved = false;
        $approved = function ($user) use (&$notApproved) {
            $notApproved = !$user->approved;

            return !$notApproved;
        };

        if (Auth::attemptWhen($request->only('email', 'password'), $approved, $request->has('remember'))) {
            $this->clearLoginAttempts($request);

            return redirect()->intended($this->redirectPath());
        }

        $this->incrementLoginAttempts($request);

        return $this->loginFailed($request, $notApproved
            ? 'Der Account wurde noch nicht freigeschaltet.'
            : 'E-Mail-Adresse oder Passwort ist falsch.');
    }

    private function loginFailed(Request $request, $message)
    {
        return redirect('login')->withInput($request->only('email'))->withErrors(['email' => $message]);
    }
}
