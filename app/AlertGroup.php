<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class AlertGroup extends Model
{
    protected $fillable = [
        'name', 'short_code', 'description', 'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean'
    ];

    //Default der Datenbank auch für neue, noch nicht gespeicherte Models
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Freigegebene Mitglieder der Gruppe. Nicht aktive Personen bleiben zugeordnet, werden aber nicht exportiert.
     */
    public function members()
    {
        return $this->belongsToMany(Client_user::class, 'alert_group_client_user', 'alert_group_id', 'client_user_id')
            ->where('client_user.approved', '=', true)
            ->withTimestamps();
    }
}
