<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Passport;

class User extends Authenticatable implements OAuthenticatable
{
    use Notifiable;
    use HasFactory;
    use HasApiTokens; //its clients() is replaced by the one below

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($user) {
            if (empty($user->ical_token)) {
                $user->ical_token = Str::uuid();
            }
        });

        //the database also deletes the memberships
        static::deleted(function ($user) {
            $user->revokeMcpConnections();
            Tag::removeOrphans();
            DB::afterCommit(fn () => ProfilePicture::delete($user));
        });
    }

    /** The database ignores invisible characters and accents, so only plain characters are allowed in an address. */
    const EMAIL_CHARACTERS = 'regex:/^[\x21-\x7E]+$/D';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'first_name', 'email', 'approved', 'role', 'password', 'mobilenumber', 'currentclient_id'
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token', 'profile_picture',
    ];

    /** Address of the profile picture, null without one. It changes with every new picture, so browsers can keep it. */
    public function pictureUrl()
    {
        return $this->profile_picture ? route('user.picture', [$this->id, $this->profile_picture], false) : null;
    }

    public function initials()
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1) . mb_substr($this->name, 0, 1));
    }

    /** Pictures are only for the members of a common client. */
    public function canSeePictureOf(User $user)
    {
        return $this->id == $user->id || $this->isSuperAdmin()
            || Client_user::where(['user_id' => $user->id, 'approved' => true])
                ->whereIn('client_id', Client_user::where(['user_id' => $this->id, 'approved' => true])->select('client_id'))->exists();
    }

    public function mobilenumberText()
    {
        return PhoneNumber::format($this->mobilenumber);
    }

    /** A number from the time before the check that was not clear enough to be converted. */
    public function hasUnclearMobilenumber()
    {
        return !empty($this->mobilenumber) && PhoneNumber::normalize($this->mobilenumber) !== $this->mobilenumber;
    }

    public function isSuperAdmin()
    {
        return $this->role == "admin";
    }

    public function isAdmin()
    {
        return $this->isAdminOfClient(Auth::user()->currentclient_id);
    }

    public function isAdminOfClient($clientID)
    {
        if (Client_user::where(['client_id' => $clientID, 'user_id' => Auth::user()->id, 'isAdmin' => true, 'approved' => true])->count() > 0)
        {
            return true;
        }
        return false;
    }

    /** AI assistants work with the rights of an approved admin of the current client, if this client has switched them on. */
    public function canUseMcp()
    {
        return config('mcp.enabled') && $this->approved && $this->isAdminOfClient($this->currentclient_id)
            && $this->currentclient()?->module_assistant;
    }

    /** The own connections, one per application. The access token expires soon, a connection lives as long as it can be refreshed. */
    public function mcpConnections()
    {
        return $this->tokens()->where('revoked', false)
            ->where(function ($query) {
                $query->where('expires_at', '>', now())
                    ->orWhereHas('refreshToken', function ($query) {
                        $query->where('revoked', false)->where('expires_at', '>', now());
                    });
            })
            ->with('client')->latest()->get()->unique('client_id');
    }

    /** End the access of all connected AI assistants or only of one application. */
    public function revokeMcpConnections($clientId = null)
    {
        $own = ['user_id' => $this->id] + ($clientId ? ['client_id' => $clientId] : []);

        Passport::authCode()->newQuery()->where($own)->update(['revoked' => true]);
        Passport::refreshToken()->newQuery()
            ->whereIn('access_token_id', Passport::token()->newQuery()->where($own)->select('id'))->update(['revoked' => true]);
        Passport::token()->newQuery()->where($own)->update(['revoked' => true]);
    }

    public function isApprovedMemberOfClient($clientId)
    {
        return Client_user::where(['client_id' => $clientId, 'user_id' => $this->id, 'approved' => true])->exists();
    }

    /**
     * Who may change the account of another user: a superadmin everybody, an admin the approved users of
     * the current client. The account of a superadmin can only be changed by its owner.
     */
    public function canChangeUser(User $user)
    {
        if ($this->id == $user->id) {
            return true;
        }
        if ($user->isSuperAdmin()) {
            return false;
        }

        return $this->isSuperAdmin()
            || ($this->isAdminOfClient($this->currentclient_id) && $user->isApprovedMemberOfClient($this->currentclient_id));
    }

    public function isTrainingEditor()
    {
        if (Client_user::where(['client_id' => Auth::user()->currentclient_id, 'user_id' => Auth::user()->id, 'isTrainingEditor' => true, 'approved' => true])->count() > 0)
        {
            return true;
        }
        return false;
    }

    public function isTrainingEditorOfClient($clientID)
    {
        if (Client_user::where(['client_id' => $clientID, 'user_id' => Auth::user()->id, 'isTrainingEditor' => true, 'approved' => true])->count() > 0)
        {
            return true;
        }
        return false;
    }

    public function isStatisticEditor()
    {
        if (Client_user::where(['client_id' => Auth::user()->currentclient_id, 'user_id' => Auth::user()->id, 'isStatisticEditor' => true, 'approved' => true])->count() > 0)
        {
            return true;
        }
        return false;
    }

    public function isStatisticEditorOfClient($clientID)
    {
        if (Client_user::where(['client_id' => $clientID, 'user_id' => Auth::user()->id, 'isStatisticEditor' => true, 'approved' => true])->count() > 0)
        {
            return true;
        }
        return false;
    }

    public function qualifications()
    {
        return $this->belongsToMany(Qualification::class, 'qualification_users')->where('client_id', '=', Auth::user()->currentclient_id)->orderBy('name');
    }

    public function qualificationsNotAssignedToUser()
    {
        $id = $this->id;
        return Qualification::leftJoin('qualification_users',function ($join) use ($id) {
            $join->on('qualifications.id', '=', 'qualification_users.qualification_id');
            $join->on('qualification_users.user_id', '=', DB::raw("'". $id. "'"));
        })->whereNull('qualification_users.qualification_id')->select('qualifications.*')
            ->where('qualifications.client_id', '=', Auth::user()->currentclient_id)->orderBy('qualifications.name');
    }

    public function hasqualification($qualificationid)
    {
        if($this->belongsToMany(Qualification::class, 'qualification_users')->where('qualification_id', '=', $qualificationid)->count() > 0){
            return true;
        }
        return false;
    }

    public function hascandidate($positionid)
    {
        if($this->hasMany(PositionCandidature::class)->where('positioncandidatures.position_id', '=', $positionid)->count() > 0){
            return true;
        }
        return false;
    }

    public function positions()
    {
        return $this->hasMany(Position::class);
    }
    
    public function authorizedpositions()
    {
        return $this->hasMany(Position::class)->join('services', 'positions.service_id', '=', 'services.id')
            ->where('services.client_id', '=', Auth::user()->currentclient_id)
            ->orderBy('services.date')->with('qualification');
    }

    public function authorizedpositions_future()
    {
        return $this->authorizedpositions()->where('services.date','>=', today());
    }

    public function client_user()
    {
        return $this->hasMany(Client_user::class);
    }

    /**
     * Zuordnung zu einer Gliederung (Status, Herkunft, Freigabe).
     */
    public function clientUserOf($clientId)
    {
        return $this->client_user->firstWhere('client_id', $clientId);
    }

    /**
     * Zentrale Zählregel für Helfer: in der Gliederung zugeordnet + freigegeben,
     * optional eingeschränkt auf bestimmte Status (Client_user::STATUS_*).
     */
    public function scopeApprovedInClient($query, $clientId, $statuses = null)
    {
        return $query->whereHas('client_user', function ($query) use ($clientId, $statuses) {
            $query->where('client_user.client_id', '=', $clientId)
                ->where('client_user.approved', '=', true);

            if ($statuses !== null) {
                $query->whereIn('client_user.activityStatus', $statuses);
            }
        });
    }

    //Aktive Helfer
    public function scopeActiveInClient($query, $clientId)
    {
        return $query->approvedInClient($clientId, [Client_user::STATUS_GREEN]);
    }

    public function clients()
    {
        return $this->hasManyThrough(
            Client::class,
            Client_user::class,
            'user_id', // Foreign key on Client_user table...
            'id', // Foreign key on clients table...
            'id', // Local key on users table...
            'client_id' // Local key on Client_user table...
        );
    }

    /** Clients that have approved the user. An application alone gives no access. */
    public function approvedClients()
    {
        return $this->clients()->where('client_user.approved', '=', true);
    }

    /** The clients that count for notifications: approved and not blocked. */
    public function activeClients()
    {
        return $this->approvedClients()->whereNull('client_user.blocked_at');
    }

    /** Only the users who want this notification (a type and a channel of NotificationSetting). */
    public function scopeWants($query, $type, $channel)
    {
        $default = NotificationSetting::DEFAULTS[$type][$channel];
        $others = NotificationSetting::where(['type' => $type, 'channel' => $channel, 'enabled' => !$default])->select('user_id');

        return $query->whereIn('users.id', $others, 'and', $default);
    }

    public function scopeWantsMail($query, $type)
    {
        return $query->wants($type, NotificationSetting::MAIL);
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function routeNotificationForWebPush()
    {
        return $this->pushSubscriptions;
    }

    public function notificationSettings()
    {
        return $this->hasMany(NotificationSetting::class);
    }

    public function currentclient()
    {
        return $this->approvedClients()->where('clients.id', '=', Auth::user()->currentclient_id)->first();
    }

    public function clients_candidature()
    {
        return $this->hasManyThrough(
            Client::class,
            Client_user::class,
            'user_id', // Foreign key on Client_user table...
            'id', // Foreign key on clients table...
            'id', // Local key on users table...
            'client_id' // Local key on Client_user table...
        )->where(['client_user.approved' => false]);
    }

    public function holidaysInFuture()
    {
        return $this->hasMany(Holiday::class)->where('to','>=', today());
    }

    public function services_inHolidayList()
    {
        $servicesList = [];
        foreach ($this->holidaysInFuture()->get() as $holiday)
        {
            $from = $holiday->from->startOfDay();
            $to = $holiday->to->endOfDay();
            $services = Service::where('date','>=', today())->where('client_id', '=', Auth::user()->currentclient_id)
                ->with(['positions.candidatures.user'=> function ($query) {
                    $query->where('id', '=', Auth::user()->id);
                }])
                ->where(function($query) use ($from, $to) {
                    $query->whereBetween('date', [$from,$to])
                        ->orWhereBetween('dateEnd', [$from,$to]);
                })
                ->pluck('id')->toArray();
            $servicesList = array_merge($servicesList, $services);
        }

        return $servicesList;
    }

    public function trainings_inHolidayList()
    {
        $trainingsList = [];
        foreach ($this->holidaysInFuture()->get() as $holiday)
        {
            $from = $holiday->from->startOfDay();
            $to = $holiday->to->endOfDay();
            $trainings = Training::where('date','>=', today())->where('client_id', '=', Auth::user()->currentclient_id)
                ->with(['positions.candidatures.user'=> function ($query) {
                    $query->where('id', '=', Auth::user()->id);
                }])
                ->where(function($query) use ($from, $to) {
                    $query->whereBetween('date', [$from,$to])
                        ->orWhereBetween('dateEnd', [$from,$to]);
                })
                ->pluck('id')->toArray();
            $trainingsList = array_merge($trainingsList, $trainings);
        }

        return $trainingsList;
    }

    public function position_inHolidayList(Position $position)
    {
        //Service
        if(empty($position->training)) {
            return $this->services_inHolidayList();
        }

        //Training
        return $this->trainings_inHolidayList();
    }

    public function services()
    {
        return $this->hasManyThrough(Service::class, Position::class, 'user_id', 'id', 'id', 'service_id');
    }

    public function serviceInformation()
    {
      return $this->hasMany(ServiceInformation::class);
    }

    //get all SurveyUser of a specific survey
    public function mySurveyUser($surveyId)
    {
        return $this->hasMany(Survey_user::class)->where('survey_id',$surveyId);
    }

    //get all SurveyUser related to this user
    public function mySurveyUsers()
    {
        return $this->hasMany(Survey_user::class);
    }

    //get all open SurveyUser related to this user
    public function myOpenSurveyUsers()
    {
        //get all serveys of clients in Daterange
        $surveys = $this->currentclient()->Surveys()
            ->where(function($query) {
                $query->where('dateStart', '<=', Carbon::now())
                ->orWhereNull('dateStart');
            })
            ->where(function($query) {
                $query->where('dateEnd', '>=', Carbon::now())
                    ->orWhereNull('dateEnd');
            })
            //check already voted surveys
            ->leftJoin('survey_users', function($join) {
                $join->on('survey_users.survey_id', '=', 'surveys.id')
                    ->where('survey_users.user_id', '=', $this->id);
            })
            ->where(function($query) {
                $query->whereNull('survey_users.survey_id')
                    ->orWhere(function($query) {
                        $query->whereNull('survey_users.vote')
                            ->whereDate('survey_users.rememberAt', '<=', Carbon::today());
                    });
            })
            //check qualification
            ->leftJoin('qualification_users', function($join) {
                $join->on('qualification_users.qualification_id', '=', 'surveys.qualification_id')
                    ->where('qualification_users.user_id', '=', $this->id);
            })
            ->where(function($query) {
                $query->whereNull('surveys.qualification_id')
                    ->orWhere(function($query) {
                        $query->whereNotNull('qualification_users.user_id');
                    });
            })
            ->select('surveys.*')
            ->orderBy('surveys.id');

        return $surveys;
    }

    public function revokeIcalToken(): void
    {
        $this->ical_token = (string) Str::uuid();
        $this->save();
    }
}
