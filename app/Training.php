<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class Training extends Model
{
    use HasTags;

    protected $fillable = [
        'title', 'client_id', 'content', 'date', 'dateEnd', 'location', 'sendbydatetime',
    ];

    protected $casts = [
        'date' => 'datetime',
        'dateEnd' => 'datetime',
        'sendbydatetime' => 'datetime'
    ];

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

    public function positionwithQualification($qualifiaction_id)
    {
        return $this->positions()->where('qualification_id', $qualifiaction_id);
    }

    public function hasUserPositions($userid)
    {
        return $this->hasMany(Training_user::class, 'training_id', 'id')->where('user_id', '=', $userid)->count() > 0 ? true : false;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function training_users()
    {
        return $this->hasMany(Training_user::class, 'training_id', 'id');
    }

    /** The description without HTML, paragraphs and lists as lines. */
    public function contentText(): ?string
    {
        $text = preg_replace('/>\s+</u', '><', (string) $this->content);
        $text = preg_replace('/<br[^>]*>/i', "\n", $text);
        $text = preg_replace('/<\/(p|h[1-6]|div|li|ul|ol)[^>]*>/i', "\n", $text);
        $text = preg_replace('/<(p|h[1-6]|div|li|ul|ol)[^>]*>/i', '', $text);
        $text = strip_tags($text);
        $text = str_replace('&nbsp;', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/^[ \t]+$/m', '', $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
