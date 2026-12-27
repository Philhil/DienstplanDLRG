<?php

namespace App\Http\Controllers;

use App\Tag;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /** Rights are always those in the current client, so an id of another client must not be used with them. */
    protected function ensureCurrentClient($client_id)
    {
        if ($client_id != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }
    }

    /** Tags chosen in a form, to be checked before anything is saved. Null if the form had no tags. */
    protected function requestedTags(Request $request)
    {
        if (!$request->has('tags')) {
            return null;
        }

        $ids = Tag::ids($request->input('tags'));
        if (Tag::selectable()->whereIn('id', $ids)->count() != count($ids)) {
            abort(402, "Nope.");
        }

        return $ids;
    }

    /** Tags in the URL of a list. Unknown and invisible ones are ignored, e.g. after changing the client. */
    protected function filterTags(Request $request)
    {
        return Tag::selectable()
            ->whereIn('id', Tag::ids($request->query('tags')))->pluck('id')->all();
    }

    /** Filter of a list that remembers it. A plain link with tags is used as well, but changes nothing. */
    protected function rememberedFilterTags(Request $request, $list)
    {
        //sent by the form and by the reset link
        if ($request->has('filter')) {
            Tag::rememberFilter($list, $this->filterTags($request));
            throw new HttpResponseException(redirect($request->fullUrlWithoutQuery(['filter', 'tags'])));
        }

        return $request->has('tags') ? $this->filterTags($request) : Tag::rememberedFilter($list);
    }
}
