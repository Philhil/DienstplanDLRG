<?php

namespace App\Actions;

use App\Events\OnCreateNews;
use App\News;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Creates news in the current client and sends them by mail, used by the web form and the MCP server. */
class CreateNews
{
    /**
     * @param  array  $attributes  title, content (HTML)
     * @param  array  $qualificationIds  only users with one of them get the mail, without any everybody does
     * @param  array|null  $tags  ids of tags of the client
     */
    public function create(array $attributes, array $qualificationIds, ?array $tags = null): News
    {
        return DB::transaction(function () use ($attributes, $qualificationIds, $tags) {
            $news = new News($attributes);
            $news->user_id = Auth::id();
            $news->client_id = Auth::user()->currentclient_id;
            $news->save();
            $news->qualifications()->sync($qualificationIds);
            $news->syncTags($tags);

            //also after a transaction around this one: no mail about news that were not saved
            DB::afterCommit(fn () => event(new OnCreateNews($news)));

            return $news;
        });
    }
}
