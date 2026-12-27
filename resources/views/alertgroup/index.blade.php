@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Alarmgruppen
                    <small>Gruppen für die Alarmierung, z. B. SEG oder WRZ. Export und Zuordnung über die Mitgliederansicht. Nicht aktive Personen werden nie exportiert.</small>
                </h2>
                <ul class="header-dropdown m-r--5">
                    <a href="{{ route('alertgroup.create') }}" class="btn btn-success waves-effect">
                        <i class="material-icons">playlist_add</i>
                        <span>Hinzufügen</span>
                    </a>
                </ul>
            </div>
            <div class="body table-responsive">
                <table class="table table-striped">
                    <thead>
                    <tr><th>Kürzel</th><th>Name</th><th>Beschreibung</th>@foreach(\App\Client_user::STATUS_LABELS as $label)<th>{{$label}}</th>@endforeach<th>Gruppe</th><th>Aktion</th></tr>
                    </thead>
                    <tbody>
                    @forelse($alertgroups as $alertgroup)
                        <tr>
                            <td>{{$alertgroup->short_code}}</td>
                            <td>{{$alertgroup->name}}</td>
                            <td>{{$alertgroup->description}}</td>
                            <td>{{$alertgroup->green_count}}</td>
                            <td>{{$alertgroup->yellow_count}}</td>
                            <td>{{$alertgroup->red_count}}</td>
                            <td>{{$alertgroup->is_active ? 'aktiv' : 'deaktiviert'}}</td>
                            <td>
                                <a href="{{ route('alertgroup.show', $alertgroup->id) }}" class="btn btn-info waves-effect" title="Mitglieder">
                                    <i class="material-icons">group</i>
                                </a>
                                <a href="{{ route('alertgroup.edit', $alertgroup->id) }}" class="btn btn-warning waves-effect" title="Bearbeiten">
                                    <i class="material-icons">mode_edit</i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">Noch keine Alarmgruppen angelegt</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
