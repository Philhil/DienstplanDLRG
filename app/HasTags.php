<?php

namespace App;

/** For models with a client_id. New models also have to be added to Tag::TAGGABLES. */
trait HasTags
{
    protected static function bootHasTags()
    {
        static::deleted(function ($model) {
            $model->tags()->detach();
        });
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable')->ordered();
    }

    /** Loads the tags the user may see, for the labels in lists. */
    public function scopeWithVisibleTags($query)
    {
        return $query->with(['tags' => function ($query) {
            $query->visible();
        }]);
    }

    /** Objects with at least one of the tags; without tags there is no filter. */
    public function scopeWithTags($query, array $ids)
    {
        if (empty($ids)) {
            return $query;
        }

        return $query->whereHas('tags', function ($query) use ($ids) {
            $query->whereIn('tags.id', $ids);
        });
    }

    /** Sorted by the first visible tag of each object, objects without tags at the end. */
    public function scopeOrderByTag($query)
    {
        return $query->orderBy(
            Tag::selectRaw("coalesce(min(concat(lpad(tags.sortorder, 4, '0'), tags.name)), '9999')")
                ->visible()->join('taggables', 'taggables.tag_id', '=', 'tags.id')
                ->where('taggables.taggable_type', $this->getMorphClass())
                ->whereColumn('taggables.taggable_id', $this->qualifyColumn('id'))
        );
    }

    /** Null (the form had no tags) changes nothing. Internal tags stay if the user cannot see them. */
    public function syncTags(?array $ids)
    {
        if ($ids === null) {
            return;
        }

        Tag::ensureOfClient($ids, $this->client_id);
        if (!Tag::seesInternal()) {
            $ids = array_merge($ids, $this->tags()->where('tags.internal', true)->pluck('tags.id')->all());
        }
        $this->tags()->sync($ids);
    }
}
