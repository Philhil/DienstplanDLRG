<?php

namespace App\Http\Controllers;

use App\Events\OnCreateNews;
use App\News;
use App\Qualification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NewsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $filterTags = $this->filterTags($request);
        $sortByTag = $request->query('sort') == 'tag';
        $newss = News::where('client_id', '=', Auth::user()->currentclient_id)
            ->withVisibleTags()->withTags($filterTags)->when($sortByTag, function ($query) { $query->orderByTag(); })
            ->orderBy('created_at', 'DESC')->with('user', 'qualification')->paginate(15)->withQueryString();
        return view('news.index', compact('newss', 'filterTags'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $news = new News();
        $qualifications = Auth::user()->currentclient()->Qualifications()->pluck('name', 'id');
        return view('news.create', compact('news', 'qualifications'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $tags = $this->requestedTags($request);
        $news = new News($request->all());
        $news['user_id'] = Auth::user()->id;
        $news['client_id'] = Auth::user()->currentclient_id;
        $news['qualification_id'] = $this->ownQualificationId($request);
        $news->save();
        $news->syncTags($tags);

        event(new OnCreateNews($news));

        return redirect(action('NewsController@index'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $news = News::findOrFail($id);
        $this->ensureCurrentClient($news->client_id);
        return view('news.edit', compact('news'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $news = News::findOrFail($id);
        $this->ensureCurrentClient($news->client_id);
        $tags = $this->requestedTags($request);
        $news->title = $request->get('title');
        $news->content = $request->get('content');
        $news->save();
        $news->syncTags($tags);

        return redirect(action('NewsController@index'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if(!Auth::user()->isAdmin()) {
            abort(402, "Nope.");
        }

        $news = News::findOrFail($id);
        $this->ensureCurrentClient($news->client_id);
        $news->forceDelete();

        return redirect(action('NewsController@index'));
    }

    public function delete($id)
    {
        return $this->destroy($id);
    }

    /** Null means everybody, so an unknown value is refused and never treated as empty. */
    private function ownQualificationId(Request $request)
    {
        $request->validate(['qualification_id' => 'nullable|integer']);
        if (!$request->filled('qualification_id')) {
            return null;
        }

        $qualification = Qualification::findOrFail($request->input('qualification_id'));
        $this->ensureCurrentClient($qualification->client_id);

        return $qualification->id;
    }
}
