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

    /** Only users with at least one of these qualifications get the mail, without any everybody does. */
    public function qualifications()
    {
        return $this->belongsToMany(Qualification::class, 'news_qualification')->orderBy('name');
    }
}
