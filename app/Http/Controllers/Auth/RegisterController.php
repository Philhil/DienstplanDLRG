<?php

namespace App\Http\Controllers\Auth;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Events\UserRegistered;
use App\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Auth\RegistersUsers;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /** First choose the client, then enter the personal data for it. */
    public function showRegistrationForm(Request $request)
    {
        $id = $request->query('client');
        $client = is_string($id) && ctype_digit($id) ? Client::find($id) : null;
        if (!$client) {
            return view('auth.register-client', ['clients' => Client::orderBy('name')->get(['id', 'name'])]);
        }
        return view('auth.register', ['client' => $client]);
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'client' => 'required|integer|exists:clients,id',
            'name' => 'required|string|max:255',
            'first_name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', User::EMAIL_CHARACTERS, 'max:255', 'unique:users'],
            'password' => 'required|string|min:8',
            'captcha' => 'required|captcha',
        ], [
            'client.*' => 'Bitte wähle deine Gliederung aus.',
            'required' => 'Bitte fülle dieses Feld aus.',
            'max' => 'Bitte gib höchstens :max Zeichen ein.',
            'email.email' => 'Bitte gib eine gültige E-Mail-Adresse ein.',
            'email.unique' => 'Mit dieser E-Mail-Adresse gibt es schon ein Konto.',
            'password.min' => 'Das Passwort braucht mindestens :min Zeichen.',
            'captcha.captcha' => 'Der Code war nicht richtig. Bitte gib den neuen Code ein.',
            'email.regex' => 'Die E-Mail-Adresse darf keine Umlaute oder Sonderzeichen enthalten.',
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  array  $data
     * @return User
     */
    protected function create(array $data)
    {
        if ($data['zip'] != "spamprevention" || !empty($data['street']))
        {
            return null;
        }

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'first_name' => $data['first_name'],
                'email' => $data['email'],
                'password' => bcrypt($data['password']),
                'currentclient_id' => $data['client']
            ]);

            Client_user::create([
                'client_id' => $data['client'],
                'user_id' => $user->id,
                'isAdmin' => 0,
                'approved' => 0
            ]);

            ActivityLog::record(ActivityLog::MEMBER_APPLIED, $data['client'], $user, [], null, $user);
            return $user;
        });

        event(new UserRegistered($user, Client::find($data['client'])));
        return $user;
    }

    /**
     * Handle a registration request for the application.
     *
     * @param  \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function register(Request $request)
    {
        $validator = $this->validator($request->all());

        if ($validator->fails()) {
            $isClientValid = !$validator->errors()->has('client');
            return redirect()->route('register', $isClientValid ? ['client' => $request->input('client')] : [])
                ->withErrors($validator)
                ->withInput($request->except('password', 'captcha'));
        }

        $this->create($request->all());

        return redirect(route('auth.success'))->with('client', Client::find($request->input('client'))->name);
    }

    public function success()
    {
        return view('auth.success');
    }
}
