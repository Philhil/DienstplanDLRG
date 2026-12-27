@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
@endsection

@section('content')
    @if($errors->any())
        <div class="col-xs-12"><div class="alert alert-danger">{{$errors->first()}}</div></div>
    @endif

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    {{$alertgroup->short_code}} - {{$alertgroup->name}} @if(!$alertgroup->is_active)(deaktiviert)@endif
                    <small>{{$members->count()}} Mitglied(er). Nicht aktive Personen bleiben zugeordnet, werden aber nicht exportiert.</small>
                </h2>
            </div>
            <div class="body table-responsive">
                <form action="{{ route('alertgroup.members.remove', $alertgroup->id) }}" method="post">
                    @csrf
                    @method('DELETE')
                    @include('groupmember._persons', ['persons' => $members, 'prefix' => 'member', 'empty' => 'Noch keine Mitglieder'])
                    <button type="submit" class="btn btn-danger waves-effect" @disabled($members->isEmpty())>Auswahl entfernen</button>
                    <a href="{{ route('alertgroup.index') }}" class="btn btn-default waves-effect">Zurück</a>
                </form>
                @if($alertgroup->is_active && $members->isNotEmpty())
                    <hr>
                    <form action="{{ route('alertgroup.export', $alertgroup->id) }}" method="post">
                        @csrf
                        <div class="clearfix">
                            <div class="col-sm-4 m-r-20">
                                <label for="include_yellow">CSV-Export der Namen (ohne nicht aktive)</label>
                                <select id="include_yellow" name="include_yellow" class="form-control show-tick">
                                    <option value="0">nur aktiv</option>
                                    <option value="1">aktiv + gelegentlich aktiv</option>
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <button type="submit" class="btn btn-success waves-effect m-t-25"><i class="material-icons">file_download</i> Export erstellen</button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>

    @include('groupmember._add', ['showUrl' => route('alertgroup.show', $alertgroup->id), 'addUrl' => route('alertgroup.members.add', $alertgroup->id)])
@endsection

@section('post_body')
    @include('groupmember._script')
@endsection
