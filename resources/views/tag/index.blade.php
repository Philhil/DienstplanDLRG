@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Tags
                </h2>
                <ul class="header-dropdown m-r--5">
                    <a href="{{action('TagController@create')}}">
                        <button type="button" class="btn btn-success waves-effect">
                            <i class="material-icons">playlist_add</i>
                            <span>Hinzufügen</span>
                        </button>
                    </a>
                </ul>
            </div>
            <div class="body table-responsive">
                <p>Mit Tags können Dienste, Fortbildungen, Nachrichten, Benutzer und Qualifikationen eingeteilt, gefiltert und sortiert werden. Interne Tags sehen nur Admins. Tags an einem Benutzer sehen er selbst und die Admins.</p>
                <table class="table table-striped">
                    <thead>
                    <tr>
                        <th>Tag</th>
                        <th>Intern</th>
                        <th>Reihenfolge</th>
                        <th>Verwendet</th>
                        <th>Aktion</th>
                    </tr>
                    </thead>
                    <tbody>

                    @foreach($tags as $tag)
                        <tr>
                            <td>@include('tag._labels', ['tags' => [$tag]])</td>
                            <td>{{$tag->internal ? 'Ja' : 'Nein'}}</td>
                            <td>{{$tag->sortorder}}</td>
                            <td>{{$tag->used}}</td>
                            <td>
                                <a href="{{action('TagController@edit', $tag->id)}}" class="btn btn-warning waves-effect">
                                    <i class="material-icons">mode_edit</i>
                                </a>

                                <form method="POST" action="{{action('TagController@destroy', $tag->id)}}" style="display:inline-block"
                                      data-confirm="Tag „{{$tag->name}}“ wirklich löschen? Er wird bei {{$tag->used}} {{$tag->used == 1 ? 'Eintrag' : 'Einträgen'}} verwendet und dort entfernt."
                                      onsubmit="return confirm(this.dataset.confirm)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger waves-effect btn-delete">
                                        <i class="material-icons">delete</i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
