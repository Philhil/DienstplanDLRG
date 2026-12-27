<?php

namespace App\Http\Controllers;

use App\Events\OnCreateNews;
use App\News;
use App\Qualification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
            ->orderBy('created_at', 'DESC')->with('user', 'qualifications')->paginate(15)->withQueryString();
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

        $this->validateNews($request);
        $tags = $this->requestedTags($request);
        $qualification_ids = $this->ownQualificationIds($request);

        $news = new News($request->all());
        $news['user_id'] = Auth::user()->id;
        $news['client_id'] = Auth::user()->currentclient_id;
        DB::transaction(function () use ($news, $qualification_ids, $tags) {
            $news->save();
            $news->qualifications()->sync($qualification_ids);
            $news->syncTags($tags);
        });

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
        $this->validateNews($request);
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

    /** News without a title or a visible text make no sense. The editor also sends markup like <p>&nbsp;</p> for an empty text. */
    private function validateNews(Request $request)
    {
        $request->validate([
            'title' => 'bail|required|string|max:255',
            'content' => ['bail', 'required', 'string', function ($attribute, $value, $fail) {
                $visible = strip_tags($value, ['img', 'iframe', 'video', 'audio', 'object', 'embed', 'script']);
                //\p{Z} and \p{C}: also non-breaking and invisible spaces
                if (preg_replace('/[\s\p{Z}\p{C}]+/u', '', html_entity_decode($visible)) === '') {
                    $fail('Bitte einen Text eingeben.');
                }
            }],
        ], [
            'title.required' => 'Bitte einen Titel eingeben.',
            'title.max' => 'Der Titel darf höchstens 255 Zeichen lang sein.',
            'content.required' => 'Bitte einen Text eingeben.',
        ]);
    }

    /** No qualification means everybody, so an unknown value is refused and never left out. */
    private function ownQualificationIds(Request $request)
    {
        $request->validate([
            'qualification_ids' => 'nullable|array',
            'qualification_ids.*' => 'required|integer',
            //sent by a form opened before the update, ignoring it would mail everybody
            'qualification_id' => 'prohibited',
        ], ['qualification_id.prohibited' => 'Bitte die Empfänger noch einmal auswählen.']);

        $qualifications = Qualification::findOrFail(array_unique($request->input('qualification_ids') ?? []));
        foreach ($qualifications as $qualification) {
            $this->ensureCurrentClient($qualification->client_id);
        }

        return $qualifications->modelKeys();
    }
}
