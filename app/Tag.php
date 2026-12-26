<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Tag extends Model
{
    /** Classes of the theme on which white text is readable. */
    const COLORS = [
        'bg-red' => 'Rot',
        'bg-pink' => 'Pink',
        'bg-purple' => 'Lila',
        'bg-indigo' => 'Dunkelblau',
        'bg-blue' => 'Blau',
        'bg-teal' => 'Türkis',
        'bg-green' => 'Grün',
        'bg-deep-orange' => 'Orange',
        'bg-brown' => 'Braun',
        'bg-grey' => 'Grau',
        'bg-black' => 'Schwarz',
    ];

    /** Everything that can have tags, with the short name used in the table taggables. */
    const TAGGABLES = [
        'service' => Service::class,
        'training' => Training::class,
        'news' => News::class,
        'qualification' => Qualification::class,
        'client_user' => Client_user::class,
    ];

    protected $fillable = [
        'name', 'color', 'sortorder'
    ];

    public function scopeOrdered($query)
    {
        return $query->orderBy('tags.sortorder')->orderBy('tags.name');
    }

    /** Ids out of a request as plain numbers, without the empty value of the form. */
    public static function ids($input)
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) $input))));
    }

    /** Objects may only have tags of their own client. */
    public static function ensureOfClient(array $ids, $client_id)
    {
        if (self::where('client_id', $client_id)->whereIn('id', $ids)->count() != count($ids)) {
            abort(402, "Nope.");
        }
    }

    /** For objects deleted by the database itself (cascade) or by a query: there the event of HasTags is not fired. */
    public static function removeOrphans()
    {
        foreach (self::TAGGABLES as $type => $class) {
            DB::table('taggables')->where('taggable_type', $type)
                ->whereNotIn('taggable_id', $class::select('id'))->delete();
        }
    }
}
