<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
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

    /** Lists that remember the filter of each user. */
    const FILTER_SERVICE = 'service';
    const FILTER_TRAINING = 'training';

    /** Everything that can have tags, with the short name used in the table taggables. */
    const TAGGABLES = [
        'service' => Service::class,
        'training' => Training::class,
        'news' => News::class,
        'qualification' => Qualification::class,
        'client_user' => Client_user::class,
    ];

    protected $fillable = [
        'name', 'color', 'sortorder', 'internal'
    ];

    protected $casts = [
        'internal' => 'boolean'
    ];

    public function scopeOrdered($query)
    {
        return $query->orderBy('tags.sortorder')->orderBy('tags.name');
    }

    /** Internal tags are only for admins of the current client. */
    public static function seesInternal()
    {
        return Auth::check() && Auth::user()->isAdmin();
    }

    public function scopeVisible($query)
    {
        return self::seesInternal() ? $query : $query->where('tags.internal', false);
    }

    /** Tags of the current client the user can choose. */
    public static function selectable()
    {
        return self::where('client_id', Auth::user()->currentclient_id)->visible()->ordered();
    }

    /** All tags of a client with the number of objects that have them, for the administration. */
    public static function withUses($client_id)
    {
        return self::where('client_id', $client_id)->ordered()->select('tags.*')
            ->selectSub(DB::table('taggables')->selectRaw('count(*)')->whereColumn('tag_id', 'tags.id'), 'used')
            ->get();
    }

    /** Ids out of a request as plain numbers, without the empty value of the form. */
    public static function ids($input)
    {
        return array_values(array_unique(array_filter(array_map('intval', array_filter((array) $input, 'is_scalar')))));
    }

    /** The filter of a list (FILTER_...) is kept for each user and client, whatever the user can not see any more is left out. */
    public static function rememberedFilter($list)
    {
        return self::selectable()->whereIn('id', DB::table('user_filter_tags')
            ->where('user_id', Auth::id())->where('list', $list)->select('tag_id'))->pluck('id')->all();
    }

    public static function rememberFilter($list, array $ids)
    {
        DB::transaction(function () use ($list, $ids) {
            DB::table('user_filter_tags')->where('user_id', Auth::id())->where('list', $list)
                ->whereIn('tag_id', self::where('client_id', Auth::user()->currentclient_id)->select('id'))->delete();
            //ignore: a double tap sends the form twice
            DB::table('user_filter_tags')->insertOrIgnore(array_map(function ($id) use ($list) {
                return ['user_id' => Auth::id(), 'list' => $list, 'tag_id' => $id];
            }, $ids));
        });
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
