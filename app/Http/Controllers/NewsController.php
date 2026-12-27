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
    public function index()
    {
        $newss = News::where('client_id', '=', Auth::user()->currentclient_id)->orderBy('created_at', 'DESC')->with('user', 'qualification')->paginate(15);
        return view('news.index', compact('newss'));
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

        $news = new News($request->all());
        $news['user_id'] = Auth::user()->id;
        $news['client_id'] = Auth::user()->currentclient_id;
        $news['qualification_id'] = $this->ownQualificationId($request);
        $news->save();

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
        $news->title = $request->get('title');
        $news->content = $request->get('content');
        $news->save();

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
