<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * Protokoll: wer hat wann was (alt -> neu) warum an einem Helfer geändert bzw. exportiert.
 */
class HelperLog extends Model
{
    const TYPE_STATUS = 'status';
    const TYPE_ORIGIN = 'origin';
    const TYPE_EXPORT = 'export';

    const TYPES = [
        self::TYPE_STATUS => 'Status',
        self::TYPE_ORIGIN => 'Herkunft',
        self::TYPE_EXPORT => 'Export',
    ];

    protected $fillable = [
        'client_id', 'user_id', 'changed_by', 'type', 'old_value', 'new_value', 'reason'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
