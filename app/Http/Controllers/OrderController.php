<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Events\ClientRegistered;
use App\Events\UserRegistered;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {

            if(!env("OFFER.DIENSTPLAN", true)) {
                abort(404, "Not Supported");
            }

            return $next($request);
        });
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('order.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create($package)
    {
        if(!collect(["basic", "module", "support"])->contains($package)) {
            abort(402, "Nope.");
        }
        return view('order.order', ['package' => $package] );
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
            'first_name' => 'required|string|max:255',
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', User::EMAIL_CHARACTERS, 'max:255', 'unique:users'],
            'password' => 'required|string|min:8|confirmed',
            'client_name' => 'required|string|min:4|unique:clients,name',
            'client_billing' => 'required|string|email|min:9|max:255|regex:/(.*)dlrg\.de$/i',
            'client_billing_address' => 'required|string',
            'captcha' => 'required|captcha',
        ], ['email.regex' => 'Die E-Mail-Adresse darf keine Umlaute oder Sonderzeichen enthalten.']);
    }

    /** The modules of the ordered package. Browsers do not send the disabled checkboxes of the form, so they are not read from it. */
    private function modules(Request $request, $package)
    {
        $optional = ['module_training', 'module_stats'];

        return array_merge(['module_default'], match ($package) {
            'support' => $optional,
            'module' => array_values(array_filter($optional, fn ($module) => $request->has($module))),
            default => [],
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, $package)
    {
        //hidden fields, only bots change them
        if ($request->get('zip') != "spamprevention" || !empty($request->get('street'))) {
            return redirect('/order/create/' . $package)
                ->withErrors(['captcha' => 'Die Bestellung wurde vom Spamschutz abgelehnt.'])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $validator = $this->validator($request->all());

        if ($validator->fails()) {
            return redirect('/order/create/' . $package)
                ->withErrors($validator)
                ->withInput();
        }

        $modules = $this->modules($request, $package);

        [$client, $user] = DB::transaction(function () use ($request, $modules) {
            $client = Client::create([
                'name' => $request->get('client_name'),
                'seasonStart' => "2000-01-01",
                'isMailinglistCommunication' => false,
                'weeklyServiceviewEmail' => true,
                'mailinglistAddress' => null,
                'mailSenderName' => "Dienstplan",
                'mailReplyAddress' => $request->get('email'),
                'module_training' => in_array('module_training', $modules),
                'module_training_credit' => in_array('module_training', $modules),
                'module_statistic' => in_array('module_stats', $modules)
            ]);

            $user = User::create([
                'name' => $request->get('name'),
                'first_name' => $request->get('first_name'),
                'email' => $request->get('email'),
                'password' => bcrypt($request->get('password')),
                'currentclient_id' => $client->id
            ]);

            //add all superadmins as user
            $portalAdmins = User::where(['role' => 'admin', 'approved' => true])->get();
            foreach ($portalAdmins as $admin)
            {
                $client_user = Client_user::create([
                    'client_id' => $client->id,
                    'user_id' => $admin->id,
                    'isAdmin' => 1
                ]);
                $client_user->approved = true;
                $client_user->save();
                ActivityLog::record(ActivityLog::MEMBER_RIGHTS, $client->id, $admin, ['isAdmin' => ['old' => false, 'new' => true]]);
            }

            Client_user::create([
                'client_id' => $client->id,
                'user_id' => $user->id,
                'isAdmin' => 1,
                'approved' => 0
            ]);
            ActivityLog::record(ActivityLog::MEMBER_RIGHTS, $client->id, $user, ['isAdmin' => ['old' => false, 'new' => true]]);

            return [$client, $user];
        });

        $order = $request->except('_token', 'captcha', 'zip', 'street', 'password', 'password_confirmation', 'module_default', 'module_training', 'module_stats');
        $order += array_combine($modules, $modules);
        $order["package"] = $package;

        event(new ClientRegistered($client, $user, $order));
        return view('order.success', compact('order'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }
}
