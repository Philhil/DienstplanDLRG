<?php

namespace App\Http\Controllers;

use App\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if(!Auth::user()->isAdmin()) {
                abort(402, "Nope.");
            }

            return $next($request);
        });
    }

    /** The list is part of the page of the client. */
    public function index()
    {
        return $this->toList();
    }

    public function create()
    {
        $tag = new Tag();
        return view('tag.create', compact('tag'));
    }

    public function store(Request $request)
    {
        $tag = new Tag();
        $tag->client_id = Auth::user()->currentclient_id;

        return $this->save($request, $tag);
    }

    public function edit($id)
    {
        $tag = $this->findTag($id);
        return view('tag.create', compact('tag'));
    }

    public function update(Request $request, $id)
    {
        return $this->save($request, $this->findTag($id));
    }

    public function destroy($id)
    {
        $this->findTag($id)->delete();

        Session::flash('successmessage', 'Tag gelöscht');
        return $this->toList();
    }

    private function toList()
    {
        return redirect(action('ClientController@show', Auth::user()->currentclient_id) . '#tags');
    }

    private function findTag($id)
    {
        $tag = Tag::findOrFail($id);
        $this->ensureCurrentClient($tag->client_id);

        return $tag;
    }

    private function save(Request $request, Tag $tag)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('tags')->where('client_id', $tag->client_id)->ignore($tag->id)],
            'color' => ['required', 'string', Rule::in(array_keys(Tag::COLORS))],
            'sortorder' => ['nullable', 'integer', 'between:0,999'],
        ], [
            'name.required' => 'Bitte einen Namen eingeben.',
            'name.max' => 'Der Name darf höchstens 50 Zeichen lang sein.',
            'name.unique' => 'Es gibt schon einen Tag mit diesem Namen.',
            'color.*' => 'Bitte eine Farbe auswählen.',
            'sortorder.*' => 'Bitte eine Zahl von 0 bis 999 eingeben.',
        ]);

        $tag->fill(['internal' => $request->boolean('internal'), 'sortorder' => $data['sortorder'] ?? 0] + $data);
        $tag->save();

        Session::flash('successmessage', 'Tag gespeichert');
        return $this->toList();
    }
}
