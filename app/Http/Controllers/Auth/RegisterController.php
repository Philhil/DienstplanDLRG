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

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => 'required|string|max:255',
            'first_name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', User::EMAIL_CHARACTERS, 'max:255', 'unique:users'],
            'password' => 'required|string|min:8|confirmed',
            'captcha' => 'required|captcha',
        ], ['email.regex' => 'Die E-Mail-Adresse darf keine Umlaute oder Sonderzeichen enthalten.']);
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
                'currentclient_id' => $data['client'][0]
            ]);

            Client_user::create([
                'client_id' => $data['client'][0],
                'user_id' => $user->id,
                'isAdmin' => 0,
                'approved' => 0
            ]);

            ActivityLog::record(ActivityLog::MEMBER_APPLIED, $data['client'][0], $user, [], null, $user);
            return $user;
        });

        event(new UserRegistered($user, Client::find($data['client'][0])));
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
            return redirect('/register')
                ->withErrors($validator)
                ->withInput();
        }

        $this->create($request->all());

        return redirect(route('auth.success'));
    }

    public function success()
    {
        return view('auth.success');
    }
}
