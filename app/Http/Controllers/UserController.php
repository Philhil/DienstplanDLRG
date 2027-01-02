<?php

namespace App\Http\Controllers;

use App\ActivityLog;
use App\Client;
use App\Client_user;
use App\Events\UserApproved;
use App\NotificationSetting;
use App\PhoneNumber;
use App\Position;
use App\ProfilePicture;
use App\Qualification;
use App\Qualification_user;
use App\Service;
use App\Training;
use App\Training_user;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if(!Auth::user()->isAdmin() && !Auth::user()->isSuperAdmin()) {
            abort(402, "Nope.");
        }

        //only admins see the tags of other users, everybody the own ones in the profile
        $showTags = Auth::user()->isAdmin() && Route::current()->getPrefix() != '/superadmin';
        $filterTags = $showTags ? $this->filterTags($request) : [];

        if (Auth::user()->isSuperAdmin() && Route::current()->getPrefix() == '/superadmin')
        {
            $users = User::orderBy('name')->with('clients', 'client_user', 'qualifications')->get();
        }
        else
        {
            $users = Client::findorfail(Auth::user()->currentclient_id)->user_all()->with('clients', $showTags ? 'client_user.tags' : 'client_user', 'qualifications')
                ->when($filterTags, function ($query) use ($filterTags) {
                    $query->whereHas('client_user', function ($query) use ($filterTags) {
                        $query->where('client_user.client_id', Auth::user()->currentclient_id)->withTags($filterTags);
                    });
                })->get();
        }

        $qualifications = Auth::user()->currentclient()->Qualifications()->get();
        $authuser = Auth::user();
        //Status + Herkunft gelten je Gliederung und sind daher in der Superadmin Ansicht nicht eindeutig
        $showHelperStatus = !(Auth::user()->isSuperAdmin() && Route::current()->getPrefix() == '/superadmin');

        //only those whose number the user may change; an application alone shows no contact data
        $unclearNumbers = $users->filter(fn ($user) => $user->hasUnclearMobilenumber()
            && (!$user->isSuperAdmin() || $user->id == $authuser->id)
            && (!$showHelperStatus || $user->clientUserOf($authuser->currentclient_id)->approved));

        $blockedUsers = $showHelperStatus ? $authuser->currentclient()->blockedUsers()->get() : collect();

        $upcoming = $this->upcomingAssignments($users->modelKeys(), $showHelperStatus ? $authuser->currentclient_id : null);

        return view('user.index', compact('users', 'authuser', 'qualifications', 'showHelperStatus', 'showTags', 'filterTags', 'unclearNumbers', 'upcoming', 'blockedUsers'));

    }

    /**
     * Services and trainings from today on, shown before a user is removed.
     *
     * @param  int|null  $clientId  null: of all clients
     * @return \Illuminate\Support\Collection  user id => list of ['client' => id, 'text' => ..., 'url' => page to change it or null]
     */
    private function upcomingAssignments(array $userIds, $clientId)
    {
        $upcoming = fn ($query) => $query->where('date', '>=', today())->when($clientId, fn ($query) => $query->where('client_id', $clientId));
        //only admins can open the page, and only in the selected client
        $linked = Auth::user()->isAdmin() ? Auth::user()->currentclient_id : null;
        $entry = fn ($userId, $event, $title, $route) => ['user' => $userId, 'date' => $event->date, 'client' => $event->client_id,
            'text' => $event->date->isoFormat('dd DD.MM.YY H:mm') . ' ' . $title,
            'url' => $event->client_id == $linked ? route($route, $event->id) : null];

        $services = Position::whereIn('user_id', $userIds)->whereHas('service', $upcoming)->with('service', 'qualification')->get()
            ->map(fn ($position) => $entry($position->user_id, $position->service, $position->qualification->name, 'service.edit'));
        $trainings = Training_user::whereIn('user_id', $userIds)->whereHas('training', $upcoming)->with('training')->get()
            ->map(fn ($participation) => $entry($participation->user_id, $participation->training, $participation->training->title, 'training.edit'));

        return $services->toBase()->merge($trainings)->sortBy('date')->groupBy('user')
            ->map(fn ($entries) => $entries->map(fn ($entry) => Arr::only($entry, ['client', 'text', 'url']))->unique()->values());
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        abort(402, "Nope.");
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        abort(402, "Nope.");
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (Auth::user()->isSuperAdmin() || Auth::user()->isAdmin()) {
            $user = User::findOrFail($id);
            if ($user->id != Auth::user()->id && !Auth::user()->isSuperAdmin() && !$user->isApprovedMemberOfClient(Auth::user()->currentclient_id)) {
                abort(402, "Nope.");
            }
        }
        else
        {
            $user = Auth::user();
        }

        $saison = Auth::user()->currentclient()->Season();
        $fromYear = $saison["from"]->copy()->subYear(2)->year;
        $toYear = $saison["from"]->copy()->year;


        //get all qualification types where Trainings exsist and user has qualification
        $all_qualfications_where_trainings_exsist_and_user_has = Qualification::select('qualifications.id', 'qualifications.name')
            ->join('qualification_users', 'qualification_users.qualification_id', '=', 'qualifications.id')
            ->join('positions', 'positions.qualification_id', '=', 'qualifications.id')
            ->join('trainings', 'trainings.id', '=', 'positions.training_id')
            //not relevant if user participate
            ->where(['qualification_users.user_id' => $user->id, 'trainings.client_id' => Auth::user()->currentclient_id])
            ->whereNull('positions.service_id') //is a training and not a service
            ->whereBetween('trainings.date', [$saison["from"]->copy()->year($fromYear), $saison["to"]])
            ->groupBy('qualifications.id', 'qualifications.name')
            ->orderBy('qualifications.name')
            ->pluck('name', 'qualifications.id')->toArray();

        $years = range($fromYear,$toYear);
        $qualfication_credits = array();

        $debug = array();
        foreach ($years as $year) {
            $from = $saison["from"]->copy()->year($year);
            $year == $toYear ?  $to = Carbon::now() : $to = $saison["to"]->copy()->year($year+1);

            //get all qualifications of user with sum of credit points
            $qualfication_credits[$year] = Qualification::selectRaw('sum(credits.points) as sum_points, qualifications.id')
                ->join('qualification_users', 'qualification_users.qualification_id', '=', 'qualifications.id')
                ->join('positions', 'positions.qualification_id', '=', 'qualifications.id')
                ->join('training_users', 'training_users.position_id', '=', 'positions.id')
                ->join('credits', 'credits.position_id', '=', 'positions.id')
                ->join('trainings', 'trainings.id', '=', 'training_users.training_id')
                //user have to participate to get credits
                ->where(['qualification_users.user_id' => $user->id, 'training_users.user_id' => $user->id, 'trainings.client_id' => Auth::user()->currentclient_id])
                ->whereNull('positions.service_id') //is a training and not a service
                ->whereBetween('trainings.date', [$from, $to])
                ->groupBy('qualifications.id')
                ->pluck('sum_points', 'id')->toArray();
            $debug[$year] = [$from, $to, [$qualfication_credits[$year] ]];
        }

        //the own tags without the internal ones, these are only for admins
        $ownTags = Auth::id() == $user->id
            ? $user->client_user()->where('client_id', Auth::user()->currentclient_id)->withVisibleTags()->first()?->tags : null;

        //null hides the card: only admins see it, in their own profile. The routes are missing if the route cache is older than the switch
        $assistantConnections = Auth::id() == $user->id && $user->canUseMcp() && Route::has('assistant.destroy') ? $user->mcpConnections() : null;

        //everybody sees and changes only the own choices, null hides the card
        $notificationTypes = $notificationChoices = $mailinglistClients = null;
        if (Auth::id() == $user->id) {
            $notificationTypes = NotificationSetting::visibleTypes($user);
            $notificationChoices = $user->notificationSettings()->get()->groupBy('channel')->map->pluck('enabled', 'type');
            $mailinglistClients = $user->activeClients()->where('isMailinglistCommunication', true)->pluck('clients.name');
        }

        return view('user.profile', compact('notificationTypes', 'notificationChoices', 'mailinglistClients', 'ownTags', 'assistantConnections', 'qualfication_credits', 'all_qualfications_where_trainings_exsist_and_user_has', 'years'))->with('user', $user);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //Refuse wenn 1. kein Admin oder Superadmin
        // oder
        // 2. kein Superadmin und user hat kein client_user.client mit aktuellerUser.client
        if (!(Auth::user()->isAdminOfClient(Auth::user()->currentclient_id) || Auth::user()->isSuperAdmin())
        || (empty(Client_user::where(['user_id' => $id, 'client_id' => Auth::user()->currentclient_id])->first())) && !Auth::user()->isSuperAdmin()){
            abort(402, "Nope.");
        }

        $user = User::findorFail($id);
        $membership = $this->taggableMembership($user);
        $qualifications_assigned = $user->qualifications()->get();
        $qualifications_notassigned = $user->qualificationsNotAssignedToUser()->get();

        //null, wenn ein Superadmin einen Benutzer außerhalb der aktuellen Gliederung bearbeitet
        $client_user = $user->clientUserOf(Auth::user()->currentclient_id);
        $activity_logs = ActivityLog::ofClient(Auth::user()->currentclient_id)->aboutUser($user->id)
            ->with('actor')->newestFirst()->get();
        $origin_names = Client_user::originNames(Auth::user()->currentclient_id);

        return view('user.edit', compact('user', 'membership', 'qualifications_assigned', 'qualifications_notassigned',
            'client_user', 'activity_logs', 'origin_names'));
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
        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $user = User::findOrFail($id);
        if (!Auth::user()->canChangeUser($user)) {
            abort(402, "Nope.");
        }

        //an old number that is not clear stays as it is and must not prevent other changes
        $isOldNumber = fn ($number) => PhoneNumber::isSame($number, $user->getOriginal('mobilenumber'));
        $request->validate(
            [
                'email' => ['sometimes', 'required', 'string', 'email', User::EMAIL_CHARACTERS, 'max:255', Rule::unique('users')->ignore($user->id)],
                'mobilenumber' => ['nullable', function ($attribute, $value, $fail) use ($isOldNumber) {
                    if (!is_string($value) || (!$isOldNumber($value) && PhoneNumber::normalize($value) === null)) {
                        $fail('Diese Nummer wurde nicht erkannt. Bitte mit Vorwahl angeben, zum Beispiel 0151 12345678 oder +43 664 1234567.');
                    }
                }],
            ],
            ['email.*' => 'Diese E-Mail-Adresse kann nicht verwendet werden.']
        );

        $membership = $this->taggableMembership($user);
        $tags = $this->requestedTags($request);
        if ($tags !== null && !$membership) {
            abort(402, "Nope.");
        }

        $isSelf = Auth::user()->id == $user->id;
        //the client is changed by setcurrentclient, which checks the approval; the password only by the reset mail
        $protected = ['id', '_token', 'ical_token', 'currentclient_id', 'password', 'remember_token'];
        if ($isSelf || !Auth::user()->isSuperAdmin()) {
            array_push($protected, 'approved', 'role');
        }

        $wasApproved = $user->approved;
        $old = $this->loggedFields($user);
        $user->fill($request->except($protected));
        if ($request->filled('mobilenumber')) {
            $number = $request->input('mobilenumber');
            $user->mobilenumber = $isOldNumber($number) ? $user->getOriginal('mobilenumber') : PhoneNumber::normalize($number);
        }

        DB::transaction(function () use ($user, $isSelf, $wasApproved, $old, $membership, $tags) {
            $user->save();
            if ($membership) {
                $membership->syncTags($tags);
            }

            //only changes by others are logged
            $changes = $isSelf ? [] : ActivityLog::diff($old, $this->loggedFields($user));
            if (!empty($changes)) {
                ActivityLog::record(ActivityLog::USER_UPDATED, $this->clientForLog($user), $user, $changes);
            }

            //a superadmin who releases an account also releases it for the client it registered for
            if (!$isSelf && Auth::user()->isSuperAdmin() && !$wasApproved && $user->approved) {
                $released = Client_user::where(['user_id' => $user->id, 'client_id' => $user->currentclient_id, 'approved' => false, 'blocked_at' => null])
                    ->update(['approved' => true]);
                if ($released > 0) {
                    ActivityLog::record(ActivityLog::MEMBER_APPROVED, $user->currentclient_id, $user,
                        ['member_approved' => ['old' => false, 'new' => true]]);
                }
            }
        });

        if ($isSelf) {
            return redirect(route('home'));
        }
        //a superadmin also changes users of other clients, they are only in the list of all users
        return redirect(route($user->clientUserOf(Auth::user()->currentclient_id) ? 'user.index' : 'superadmin.user'));
    }

    /** Account data for the history. */
    private function loggedFields(User $user)
    {
        return ['approved' => (bool) $user->approved]
            + $user->only(['name', 'first_name', 'email', 'mobilenumber', 'role']);
    }

    /**
     * The client whose admins see a change of the account: always one of the user, because the entry contains
     * contact data. Without any client nobody sees it.
     */
    private function clientForLog(User $user)
    {
        $memberships = Client_user::where('user_id', $user->id)->orderBy('id')->get();
        //an application alone shows no contact data; only applications: the client the user registered for
        $approved = $memberships->where('approved', true);
        $clientIds = ($approved->isEmpty() ? $memberships : $approved)->pluck('client_id');
        foreach ($approved->isEmpty() ? [$user->currentclient_id] : [Auth::user()->currentclient_id, $user->currentclient_id] as $clientId) {
            if ($clientIds->contains($clientId)) {
                return $clientId;
            }
        }
        return $clientIds->first();
    }

    /** Tags of a user belong to the membership in the current client, only its admins set them. */
    private function taggableMembership(User $user)
    {
        return Auth::user()->isAdmin() ? $user->client_user()->where('client_id', Auth::user()->currentclient_id)->first() : null;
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

        $user = User::findOrFail($id);
        if (!Auth::user()->canChangeUser($user)) {
            abort(402, "Nope.");
        }

        DB::transaction(function () use ($user) {
            $clientIds = Client_user::where('user_id', $user->id)->distinct()->pluck('client_id');
            $user->delete();
            //every client of the user sees the deletion
            foreach ($clientIds->isEmpty() ? [null] : $clientIds as $clientId) {
                ActivityLog::record(ActivityLog::USER_DELETED, $clientId, $user);
            }
        });

        Session::flash('successmessage', 'User erfolgreich gelöscht');
        return redirect(route('superadmin.user'));
    }

    public function approve_user($id)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $user = User::findOrFail($id);
        $client_user = Client_user::where(['user_id' => $id, 'client_id' => Auth::user()->currentclient_id])->first();
        //only applicants of the own client, a blocked member is unblocked in the list
        if (empty($client_user) || $client_user->isBlocked()) {
            abort(402, "Nope.");
        }
        //another admin was faster; never lift the lock of an account, that is done by a superadmin
        if ($client_user->approved) {
            return redirect(route('user.index'));
        }

        $changes = ActivityLog::diff(
            ['member_approved' => (bool) $client_user->approved, 'approved' => (bool) $user->approved],
            ['member_approved' => true, 'approved' => true]
        );

        DB::transaction(function () use ($user, $client_user, $changes) {
            $user->approved = true;
            $user->save();

            $client_user->approved = true;
            $client_user->save();

            if (!empty($changes)) {
                ActivityLog::record(ActivityLog::MEMBER_APPROVED, $client_user->client_id, $user, $changes);
            }
        });

        $user = User::findorFail($id);
        event(new UserApproved($user, Client::find(Auth::user()->currentclient_id), Auth::user()));

        Session::flash('successmessage', $user->first_name .' '. $user->name .' wurde freigegeben');
        return redirect(route('user.index'));
    }

    public function setcurrentclient($id)
    {
        if(Auth::user()->clients()->where(['clients.id' => $id, 'client_user.approved' => 1])->count() > 0)
        {
            $user = Auth::user();
            $user->currentclient_id = $id;
            $user->save();

            return redirect()->back();
        }

        $name = Client::find($id)?->name ?? 'diese Gliederung';
        return redirect()->back()->with(['errormessage' => 'Dein User ist für ' . $name . ' noch nicht freigegeben']);
    }

    public function revokeIcalToken($id)
    {
        if (Auth::id() != $id) {
            abort(403);
        }

        $user = Auth::user();
        $user->ical_token = \Illuminate\Support\Str::uuid();
        $user->save();

        return redirect()->route('user.show', $id)->with('successmessage', 'Kalender-Link wurde zurückgesetzt. Bitte abonniere den Kalender mit dem neuen Link.');
    }

    /** The picture itself. Runs without EnsureClientAssigned, the rights only depend on common clients. */
    public function picture($id, $version)
    {
        $user = User::findOrFail($id);
        if (!Auth::user()->canSeePictureOf($user)) {
            abort(402, "Nope.");
        }

        $jpeg = $user->profile_picture === $version ? ProfilePicture::read($user) : null;
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /** Everybody uploads only the own picture. */
    public function storePicture(Request $request)
    {
        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $user = Auth::user();
        //without the input: the page also contains the form with the user data, which would be shown empty
        $refuse = fn ($message) => redirect()->route('user.show', $user->id)->withErrors(['picture' => $message]);

        if (!RateLimiter::attempt('profile-picture:' . $user->id, ProfilePicture::MAX_UPLOADS_PER_HOUR, fn () => true, 3600)) {
            return $refuse('Du hast in der letzten Stunde zu viele Bilder hochgeladen. Bitte versuche es später noch einmal.');
        }

        $validator = Validator::make($request->all(), ['picture' => ['required', 'file', 'max:' . ProfilePicture::MAX_KILOBYTES]]);
        $jpeg = $validator->fails() ? null : ProfilePicture::encode($request->file('picture')->get());
        if ($jpeg === null) {
            return $refuse('Das Bild kann nicht verwendet werden. Bitte wähle ein Bild im Format JPEG, PNG oder WebP.');
        }

        ProfilePicture::store($user, $jpeg);
        $user->profile_picture = Str::random(16);
        $user->save();

        return redirect()->route('user.show', $user->id)->with('successmessage', 'Dein Profilbild wurde gespeichert.');
    }

    /** Everybody changes only the own choices. */
    public function updateNotifications(Request $request)
    {
        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $input = $request->validate(['mail' => 'required|array', 'mail.*' => 'required|boolean', 'push' => 'array', 'push.*' => 'required|boolean']);
        DB::transaction(function () use ($input) {
            foreach (NotificationSetting::channels() as $channel) {
                NotificationSetting::choose(Auth::user(), $channel, $input[$channel] ?? []);
            }
        }, 3);

        return redirect()->route('user.show', Auth::id())->with('successmessage', 'Deine Auswahl wurde gespeichert.');
    }

    public function deletePicture($id)
    {
        if(env("IS_DEMO", false)) {
            abort(402, "Not allowed in Demo Mode.");
        }

        $user = User::findOrFail($id);
        if (!Auth::user()->canChangeUser($user)) {
            abort(402, "Nope.");
        }

        if ($user->profile_picture) {
            DB::transaction(function () use ($user) {
                $user->profile_picture = null;
                $user->save();

                //only changes by others are logged
                if (Auth::id() != $user->id) {
                    ActivityLog::record(ActivityLog::USER_UPDATED, $this->clientForLog($user), $user,
                        ['profile_picture' => ['old' => null, 'new' => 'gelöscht']]);
                }
            });
            ProfilePicture::delete($user);
        }

        return redirect()->back()->with('successmessage', 'Das Profilbild wurde gelöscht.');
    }
}
