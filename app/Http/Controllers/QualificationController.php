<?php

namespace App\Http\Controllers;

use App\Events\QualificationAssigned;
use App\Http\Requests\StoreQualification;
use App\Qualification;
use App\Qualification_user;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

class QualificationController extends Controller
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

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $filterTags = $this->filterTags($request);
        $sortByTag = $request->query('sort') == 'tag';
        $qualifications = \App\Qualification::where('client_id', '=', Auth::user()->currentclient_id)
            ->withVisibleTags()->withTags($filterTags)->when($sortByTag, function ($query) { $query->orderByTag(); })
            ->orderBy('name')->get();
        return view('qualification.index', compact('qualifications', 'filterTags'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $qualification = new Qualification();
        $qualification->defaultcount = 0;
        return view('qualification.create', compact('qualification'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreQualification $request)
    {
        $tags = $this->requestedTags($request);

        if($request->has('id') &&  $request->get('id')) {
            $quali = Qualification::findOrFail($request->get('id'));

            //check if quali is of own client
            if($quali['client_id'] != Auth::user()->currentclient_id) {
                abort(402, "Nope.");
            }

            $quali->fill($request->except(['id']));
            $quali['client_id'] = Auth::user()->currentclient_id;
            $quali->save();
        } else {
            $quali = new Qualification($request->except(['id']));
            $quali['client_id'] = Auth::user()->currentclient_id;
            $quali->save();
        }
        $quali->syncTags($tags);

        return redirect(action('QualificationController@index'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $qualification = Qualification::findorFail($id);
        if($qualification['client_id'] != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }
        return view('qualification.create', compact('qualification'));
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
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $quali = Qualification::findOrFail($id);

        //check if quali is of own client
        if($quali['client_id'] != Auth::user()->currentclient_id) {
            abort(402, "Nope.");
        }

        $quali->delete();
        return redirect(action('QualificationController@index'));
    }

    public function createQualification_User(Request $request)
    {
        //check and store the same values: query string and body may differ
        $ids = ['qualification_id' => $request->input('qualification_id'), 'user_id' => $request->input('user_id')];
        $this->ensureOwnClient($ids['qualification_id'], $ids['user_id']);

        $qualuser = Qualification_user::create($ids);

        event(new QualificationAssigned($qualuser, Auth::user()));
        return "true";
    }

    public function deleteQualification_User(Request $request, $user_id, $qualification_id)
    {
        $this->ensureOwnClient($qualification_id, $user_id);

        Qualification_user::where(['user_id' => $user_id, 'qualification_id' => $qualification_id])->delete();
        return "true";
    }

    /** Admins assign qualifications of the current client, and only to its users. */
    private function ensureOwnClient($qualification_id, $user_id)
    {
        if (Auth::user()->isSuperAdmin()) {
            return;
        }

        $client_id = Auth::user()->currentclient_id;
        if (Qualification::findOrFail($qualification_id)->client_id != $client_id || !User::findOrFail($user_id)->isApprovedMemberOfClient($client_id)) {
            abort(402, "Nope.");
        }
    }
}
