<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;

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

    /** The addresses for the mail: one mail per user who wants it, or the mailing list for news to everybody. */
    public static function mailAddresses(Client $client, array $qualificationIds): Collection
    {
        //a mailing list would reach everybody
        if (!$qualificationIds && $client->isMailinglistCommunication) {
            return collect([$client->mailinglistAddress]);
        }

        return $client->user()->wantsMail(NotificationSetting::NEWS)
            ->when($qualificationIds, fn ($query) => $query->whereIn('users.id', Qualification_user::whereIn('qualification_id', $qualificationIds)->select('user_id')))
            ->get()->unique('id')->pluck('email');
    }
}
