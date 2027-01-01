<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Client extends Model
{
    protected $table = 'clients';

    /** What the weekly mail contains. */
    const WEEKLY_CONTENTS = [
        'all' => 'Alle Dienste',
        'open' => 'Nur Dienste mit offenen Positionen',
        'open_required' => 'Nur Dienste mit offenen Pflicht-Positionen',
    ];

    protected $fillable = [
        'name',
        'seasonStart',
        'isMailinglistCommunication',
        'weeklyServiceviewEmail',
        'weeklyServiceviewContent',
        'mailinglistAddress',
        'mailSenderName',
        'mailReplyAddress',
        'defaultServiceStart',
        'defaultServiceEnd',
        'activeFrom',
        'leaveServiceAllowed',
        'leaveServiceDays',
        'module_training',
        'module_training_credit',
        'module_statistic',
        'module_survey'
    ];

    protected $casts = [
        'create_at' => 'datetime',
        'seasonStart' => 'datetime',
        'activeFrom' => 'integer',
        'leaveServiceAllowed' => 'boolean',
        'leaveServiceDays' => 'integer',
    ];

    protected $attributes = [
        'weeklyServiceviewContent' => 'all',
        'activeFrom' => 3,
        'leaveServiceAllowed' => false,
        'leaveServiceDays' => 14,
    ];

    /** Members and applicants, without the blocked ones. */
    public function user_all()
    {
        return $this->belongsToMany(User::class, 'client_user')->whereNull('client_user.blocked_at')->orderBy('name');
    }

    public function blockedUsers()
    {
        return $this->belongsToMany(User::class, 'client_user')->whereNotNull('client_user.blocked_at')->withPivot('blocked_at')
            ->orderBy('name')->orderBy('first_name');
    }

    public function user()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)->orderBy('name');
    }

    public function client_authuser()
    {
        return $this->hasMany( Client_user::class)
            ->where('user_id', '=', Auth::user()->id);
    }

    public function noAdmins()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isAdmin', '=', false)->orderBy('name');
    }

    public function Admins()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isAdmin', '=', true)->orderBy('name');
    }

    public function noTrainingEditors()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isTrainingEditor', '=', false)->orderBy('name');
    }

    public function TrainingEditors()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isTrainingEditor', '=', true)->orderBy('name');
    }

    public function noStatisticEditors()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isStatisticEditor', '=', false)->orderBy('name');
    }

    public function StatisticEditors()
    {
        return $this->belongsToMany(User::class, 'client_user')
            ->where('client_user.approved', '=', true)
            ->where('isStatisticEditor', '=', true)->orderBy('name');
    }

    public function Qualifications()
    {
        return $this->hasMany( Qualification::class)->orderBy('name');
    }

    public function News()
    {
        return $this->hasMany( News::class);
    }

    public function Services()
    {
        return $this->hasMany( Service::class);
    }

    /** Services from today until the given day, $content is a key of WEEKLY_CONTENTS. */
    public function servicesForMail(Carbon $until, $content)
    {
        $services = $this->Services()->where([['date', '>=', today()], ['date', '<=', $until]])->orderBy('date');

        if ($content == 'open') {
            $services->has('openpositions');
        } elseif ($content == 'open_required') {
            $services->has('openpositions_required');
        }

        return $services;
    }

    public function Trainings()
    {
        return $this->hasMany( Training::class);
    }

    public function ServiceInformation()
    {
        return $this->hasMany( ServiceInformation::class);
    }

    public function Season()
    {
        $season = $this->seasonStart;
        $season->year((int)Carbon::now()->format('Y'));

        if ($season->isFuture())
        {
            $from = $season->copy()->subYears(1);
            $to = $season;
        }
        else
        {
            $from = $season;
            $to = $season->copy()->addYear();
        }
        return ["from" => $from, "to" => $to];
    }

    public function Surveys()
    {
        return $this->hasMany( Survey::class);
    }
}
