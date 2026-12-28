<?php

namespace App;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    use HasTags;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'date', 'hastoauthorize', 'comment', 'dateEnd', 'location'
    ];

    protected $casts = [
        'date' => 'datetime',
        'dateEnd' => 'datetime',
        'finalized_at' => 'datetime'
    ];

    protected $attributes = array(
        'hastoauthorize' => 1,
    );

    public function positions()
    {
        return $this->hasMany(Position::class);
    }

    public function openpositions()
    {
        return $this->hasMany(Position::class)->whereNull('user_id');
    }


    public function openpositions_required()
    {
        return $this->hasMany(Position::class)->whereNull('user_id')
            ->where('requiredposition', '=', 1);
    }

    public function assignpositions()
    {
        return $this->hasMany(Position::class)->whereNotNull('user_id');
    }

    public function positionwithQualification($qualifiaction_id)
    {
        return $this->positions()->where('qualification_id', $qualifiaction_id);
    }

    public function userIsServiceFocal($user_id)
    {
        return $this->hasMany(Position::class)->where('user_id','=', $user_id)->where('service_focal', '=', 1);
    }

    public function serviceInformation()
    {
        return $this->hasOne(ServiceInformation::class);
    }

    public function hasUserPositions($userid)
    {
        return $this->hasMany(Position::class)->where('user_id', '=', $userid)->count() > 0 ? true : false;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /** Last day on which users may remove themselves from this service. */
    public function leavableUntil()
    {
        return $this->date->copy()->startOfDay()->subDays($this->client->leaveServiceDays);
    }

    /** Whether assigned users may remove themselves now. For a certain user see Position::canBeLeftBy(). */
    public function canBeLeft()
    {
        return $this->client->leaveServiceAllowed && empty($this->finalized_at)
            && $this->date->isFuture() && $this->leavableUntil()->gte(Carbon::today());
    }

    /** For the hint. If it is possible until the start of the service, no hint is needed. */
    public function leavingIsTooLate()
    {
        return $this->client->leaveServiceAllowed && $this->client->leaveServiceDays > 0
            && $this->leavableUntil()->lt(Carbon::today());
    }
}
