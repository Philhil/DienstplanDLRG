<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Events\UserRegistered;
use App\Mail\UserDecline;
use App\Tag;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if(!Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        $clients = Client::orderBy('name')->with('user')->get();
        return view('client.index')->with('clients', $clients);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if(!Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        $client = new Client();
        return view('client.create')->with('client', $client);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if(!Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $validatedData = $request->validate([
            'name' => 'required|unique:clients|max:255',
            'seasonStart' => 'required|date_format:d.m',
            'isMailinglistCommunication' => 'boolean',
            'weeklyServiceviewEmail' => 'boolean',
            'weeklyServiceviewContent' => ['sometimes', 'required', Rule::in(array_keys(Client::WEEKLY_CONTENTS))],
            //with 1 nobody could be "gelegentlich aktiv"
            'activeFrom' => ['sometimes', 'required', 'integer', 'between:2,100'],
            'leaveServiceAllowed' => 'boolean',
            'leaveServiceDays' => ['sometimes', 'required', 'integer', 'between:0,365'],
            'mailinglistAddress' => 'required_with:isMailinglistCommunication',
            'mailSenderName' => 'required|alpha_dash|max:255',
            'mailReplyAddress' => 'required|email|max:255',
            'defaultServiceStart' => 'required',
            'defaultServiceEnd' => 'required'
        ], ['seasonStart.date_format' => 'Bitte Tag und Monat angeben, z.B. 01.03.', 'activeFrom.*' => 'Bitte eine ganze Zahl von 2 bis 100 angeben.', 'leaveServiceDays.*' => 'Bitte eine ganze Zahl von 0 bis 365 angeben.']);

        $client = new Client($request->all());
        $client->seasonStart = Carbon::createFromFormat('d.m', $request->get("seasonStart"));
        $client->weeklyServiceviewEmail = isset($request['weeklyServiceviewEmail']);
        $client->isMailinglistCommunication = isset($request['isMailinglistCommunication']);
        $client->leaveServiceAllowed = isset($request['leaveServiceAllowed']);
        DB::transaction(function () use ($client) {
            $client->save();

            $client_user = new Client_user(['user_id' => Auth::user()->id, 'client_id' => $client->id, 'isAdmin' => true]);
            $client_user->approved = true;
            $client_user->save();
            ActivityLog::record(ActivityLog::MEMBER_RIGHTS, $client->id, Auth::user(), ['isAdmin' => ['old' => false, 'new' => true]]);
        });

        Session::flash('message', $client->name . ' erfolgreich angelegt!');
        return redirect(action('ClientController@show', [$client->id]));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        return $this->edit($id);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (!Auth::user()->isAdminOfClient($id) && !Auth::user()->isSuperAdmin()){
            abort(402, "Nope.");
        }

        $client = Client::findOrFail($id);
        $usersOfClient = $client->noAdmins()->get();
        $adminsOfClient = $client->Admins()->get();
        $notrainingeditorsOfClient = $client->noTrainingEditors()->get();
        $trainingeditorsOfClient = $client->TrainingEditors()->get();
        $nostatisticeditorsOfClient = $client->noStatisticEditors()->get();
        $statisticeditorsOfClient = $client->StatisticEditors()->get();
        //tags are always managed in the current client
        $tags = Auth::user()->isAdmin() && $client->id == Auth::user()->currentclient_id ? Tag::withUses($client->id) : null;

        return view('client.edit', compact('client', 'tags', 'usersOfClient', 'adminsOfClient', 'notrainingeditorsOfClient', 'trainingeditorsOfClient', 'nostatisticeditorsOfClient', 'statisticeditorsOfClient'));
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
        if (!Auth::user()->isAdminOfClient($id) && !Auth::user()->isSuperAdmin()){
            abort(402, "Nope.");
        }

        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $validatedData = $request->validate([
            'name' => ['required', Rule::unique('clients')->ignore((int) $id), 'max:255'],
            'seasonStart' => 'required|date_format:d.m',
            'isMailinglistCommunication' => 'boolean',
            'weeklyServiceviewEmail' => 'boolean',
            'weeklyServiceviewContent' => ['sometimes', 'required', Rule::in(array_keys(Client::WEEKLY_CONTENTS))],
            //with 1 nobody could be "gelegentlich aktiv"
            'activeFrom' => ['sometimes', 'required', 'integer', 'between:2,100'],
            'leaveServiceAllowed' => 'boolean',
            'leaveServiceDays' => ['sometimes', 'required', 'integer', 'between:0,365'],
            'mailinglistAddress' => 'required_with:isMailinglistCommunication',
            'mailSenderName' => 'required|max:255',
            'mailReplyAddress' => 'required|email|max:255',
            'defaultServiceStart' => 'required',
            'defaultServiceEnd' => 'required'
        ], ['seasonStart.date_format' => 'Bitte Tag und Monat angeben, z.B. 01.03.', 'activeFrom.*' => 'Bitte eine ganze Zahl von 2 bis 100 angeben.', 'leaveServiceDays.*' => 'Bitte eine ganze Zahl von 0 bis 365 angeben.']);
        
        $client = Client::findorfail($id);
        $client->fill($request->except(['id', 'module_training', 'module_training_credit', 'module_statistic', 'module_survey', 'module_assistant']));
        $client->seasonStart = Carbon::createFromFormat('d.m', $request->get("seasonStart"));
        $client->weeklyServiceviewEmail = isset($request['weeklyServiceviewEmail']);
        $client->isMailinglistCommunication = isset($request['isMailinglistCommunication']);
        $client->leaveServiceAllowed = isset($request['leaveServiceAllowed']);
        $client->save();

        Session::flash('message', $client->name . ' gespeichert!');
        return $this->edit($id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if(!Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        //Cascate deleting: user_client, news, qualifications, services (services->Position, services->Position->PositionCandidates)

        Client::findorfail($id)->Delete();

        return redirect(action('ClientController@index'));
    }

    /**
     * Set Admin rights to the specified resource and user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool as String :D
     */
    public function adminClient_User(Request $request)
    {
        $clientuser = Client_user::where(['client_id' => $request->get('client_id'), 'user_id' => $request->get('user_id')])->first();

        if (!is_null($clientuser))
        {
            //kann nur von admins oder superadmin erfolgen.
            if(!Auth::user()->isAdminOfClient($request->get('client_id')) && !Auth::user()->isSuperAdmin()) {
                abort(402, "Nope.");
            }

            $isAdmin = $request->get('isAdmin');

            if ($isAdmin)
            { //set admin
                $this->changeRight($clientuser, 'isAdmin', true);
                return "true";
            }
            else if(Client_user::where(['client_id' => $request->get('client_id'), 'isAdmin' => true, 'approved' => true])->count() > 1) //es muss immer min. 1 admin einem client zugeordnet sein
            { //remove admin
                $this->changeRight($clientuser, 'isAdmin', false);
                return "true";
            }
        }
        return "false";
    }

    /**
     * Set TrainingEditor rights to the specified resource and user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool as String :D
     */
    public function trainingeditorClient_User(Request $request)
    {
        $clientuser = Client_user::where(['client_id' => $request->get('client_id'), 'user_id' => $request->get('user_id')])->first();

        if ( !is_null($clientuser))
        {
            //kann nur von admins oder superadmin erfolgen.
            if(!Auth::user()->isAdminOfClient($request->get('client_id')) && !Auth::user()->isSuperAdmin()) {
                abort(402, "Nope.");
            }

            $this->changeRight($clientuser, 'isTrainingEditor', $request->get('isTrainingEditor') == 1);
            return "true";
        }
        return "false";
    }

    /**
     * Set StatisticEditor rights to the specified resource and user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool as String :D
     */
    public function statisticeditorClient_User(Request $request)
    {
        $clientuser = Client_user::where(['client_id' => $request->get('client_id'), 'user_id' => $request->get('user_id')])->first();

        if ( !is_null($clientuser))
        {
            //kann nur von admins oder superadmin erfolgen.
            if(!Auth::user()->isAdminOfClient($request->get('client_id')) && !Auth::user()->isSuperAdmin()) {
                abort(402, "Nope.");
            }

            $this->changeRight($clientuser, 'isStatisticEditor', $request->get('isStatisticEditor') == 1);
            return "true";
        }
        return "false";
    }

    private function changeRight(Client_user $clientuser, $right, $value)
    {
        $changes = ActivityLog::diff([$right => (bool) $clientuser->$right], [$right => $value]);
        if (empty($changes)) {
            return;
        }

        DB::transaction(function () use ($clientuser, $right, $value, $changes) {
            $clientuser->$right = $value;
            $clientuser->save();
            ActivityLog::record(ActivityLog::MEMBER_RIGHTS, $clientuser->client_id, $clientuser->user, $changes);
        });
    }

    public function apply()
    {
        $clients = Client::orderBy('name')->with('client_authuser')->get();
        return view('client.apply')->with('clients', $clients);
    }

    public function applyrequest($id)
    {
        if (!Client_user::where(['user_id' => Auth::user()->id, 'client_id' => $id])->count() > 0) {
            DB::transaction(function () use ($id) {
                Client_user::create(['user_id' => Auth::user()->id, 'client_id' => $id]);
                ActivityLog::record(ActivityLog::MEMBER_APPLIED, $id, Auth::user());
            });
            event(new UserRegistered(Auth::user(), Client::find($id)));
        }
        return redirect()->back();
    }

    public function applyrevert($id)
    {
        DB::transaction(function () use ($id) {
            if (Client_user::where(['user_id' => Auth::user()->id, 'client_id' => $id, 'approved' => 0, 'blocked_at' => null])->forceDelete() > 0) {
                ActivityLog::record(ActivityLog::MEMBER_WITHDRAWN, $id, Auth::user());
            }
        });
        Tag::removeOrphans();
        return redirect()->back();
    }

    /** Every admin of the client can block a member, only for this client. */
    public function blockuser(Request $request, $client_id, $user_id)
    {
        $membership = $this->membershipToBlock($client_id, $user_id);
        if ($membership->user->isSuperAdmin()) {
            abort(402, "Nope.");
        }
        $request->validate(['reason' => 'nullable|string|max:191']);

        DB::transaction(function () use ($membership, $request) {
            $membership = Client_user::lockForUpdate()->findOrFail($membership->id);
            if ($membership->approved) {
                $membership->block($request->input('reason'));
            }
        });

        return redirect(route('user.index'))->with('successmessage', $membership->user->first_name . ' ' . $membership->user->name . ' wurde gesperrt');
    }

    public function unblockuser($client_id, $user_id)
    {
        $membership = $this->membershipToBlock($client_id, $user_id);

        DB::transaction(function () use ($membership) {
            $membership = Client_user::lockForUpdate()->findOrFail($membership->id);
            if ($membership->isBlocked()) {
                $membership->unblock();
            }
        });

        return redirect(route('user.index'))->with('successmessage', $membership->user->first_name . ' ' . $membership->user->name . ' ist nicht mehr gesperrt');
    }

    private function membershipToBlock($client_id, $user_id)
    {
        if ((!Auth::user()->isAdminOfClient($client_id) && !Auth::user()->isSuperAdmin()) || env("IS_DEMO", false)) {
            abort(402, "Nope.");
        }

        $membership = Client_user::where(['client_id' => $client_id, 'user_id' => $user_id])->firstOrFail();
        //nobody blocks himself, so an admin always remains
        if ($membership->user_id == Auth::id()) {
            abort(402, "Nope.");
        }

        return $membership;
    }

    /**
     * Declines the request of an applicant. The request is deleted, so the person can send a new one. An account that
     * was never approved and has no other client is deleted as well: nobody could log in with it or register again.
     */
    public function declineuser(Request $request, $client_id, $user_id)
    {
        if ((!Auth::user()->isAdminOfClient($client_id) && !Auth::user()->isSuperAdmin()) || env("IS_DEMO", false)) {
            abort(402, "Nope.");
        }
        $reason = $request->validate(['reason' => 'nullable|string|max:191'])['reason'] ?? null;

        $mail = DB::transaction(function () use ($client_id, $user_id, $reason) {
            $user = User::lockForUpdate()->findOrFail($user_id);
            $membership = Client_user::where(['client_id' => $client_id, 'user_id' => $user_id])->lockForUpdate()->firstOrFail();
            //another admin was faster
            if ($membership->approved || $membership->isBlocked()) {
                return null;
            }

            $membership->delete();
            ActivityLog::record(ActivityLog::MEMBER_DECLINED, $client_id, $user, [], $reason);

            $isDeleted = $user->wasNeverApproved() && !Client_user::where('user_id', $user->id)->exists();
            if ($isDeleted) {
                $user->delete();
                ActivityLog::record(ActivityLog::USER_DELETED, $client_id, $user);
            }

            return new UserDecline($user, Client::findOrFail($client_id), $reason, $isDeleted, Auth::user()->first_name);
        });
        if (!$mail) {
            return redirect(route('user.index'))->withErrors(['user' => 'Diese Anfrage ist nicht mehr offen.']);
        }

        Tag::removeOrphans();
        Mail::to($mail->email)->queue($mail);

        return redirect(route('user.index'))->with('successmessage', 'Die Anfrage von ' . $mail->name . ' wurde abgelehnt');
    }

    public function removeuser($client_id, $user_id)
    {
        if(!Auth::user()->isAdminOfClient($client_id) && !Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $user = User::findOrFail($user_id);
        if ($user->id != Auth::user()->id)
        {
            DB::transaction(function () use ($user, $client_id) {
                if ($user->currentclient_id == $client_id)
                {
                    $user->currentclient_id = NULL;
                    $user->save();
                }

                if (Client_user::where(['user_id' => $user->id, 'client_id' => $client_id])->forceDelete() > 0) {
                    ActivityLog::record(ActivityLog::MEMBER_REMOVED, $client_id, $user);
                }
            });
            Tag::removeOrphans();
        }

        return redirect()->back();
    }

    /**
     * Update the specified module of this ressource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function module(Request $request)
    {
        if (!Auth::user()->isSuperAdmin() || !$request->has('client_id') || !$request->has('module') || !$request->has('state')){
            abort(402, "Nope.");
        }

        $client = Client::findorfail($request->get('client_id'));
        $modules = function () use ($client) {
            return array_map('boolval', $client->only(['module_survey', 'module_training', 'module_training_credit', 'module_statistic', 'module_assistant']));
        };
        $old = $modules();

        switch ($request->get('module')){
            case "module_survey":
                $client->module_survey = $request->get('state') == "true" ? 1 : 0;
                break;
            case "module_training":
                $client->module_training = $request->get('state') == "true" ? 1 : 0;
                break;
            case "module_training_credit":
                $client->module_training_credit = $request->get('state') == "true" ? 1 : 0;
                break;
            case "module_statistic":
                $client->module_statistic = $request->get('state') == "true" ? 1 : 0;
                break;
            case "module_assistant":
                $client->module_assistant = $request->get('state') == "true" ? 1 : 0;
                break;
        }

        DB::transaction(function () use ($client, $old, $modules) {
            $client->save();
            $changes = ActivityLog::diff($old, $modules());
            if (!empty($changes)) {
                ActivityLog::record(ActivityLog::CLIENT_MODULES, $client->id, $client, $changes);
            }
        });

        Session::flash('alert-success', 'Modul erfolgreich gespeichert!');
        return "true";
    }
}
