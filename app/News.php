<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class News extends Model
{
    protected $table = 'newss';

    use HasFactory;
    use HasTags;

    protected $fillable = [
        'title', 'content',
    ];

    protected $casts = [
        'create_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /** Only users with this qualification get the mail, without one everybody does. */
    public function qualification()
    {
        return $this->belongsTo(Qualification::class);
    }
}
