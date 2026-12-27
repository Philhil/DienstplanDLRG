@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>{{$alertgroup->exists ? 'Alarmgruppe bearbeiten' : 'Alarmgruppe anlegen'}}</h2>
            </div>
            <div class="body">
                <form action="{{ $alertgroup->exists ? route('alertgroup.update', $alertgroup->id) : route('alertgroup.store') }}" method="post">
                    @csrf
                    @if($alertgroup->exists)
                        @method('PUT')
                    @endif

                    @foreach([
                        ['short_code', 'Kürzel *', 'z. B. SEG', 20],
                        ['name', 'Name *', 'z. B. Schnelleinsatzgruppe', 191],
                        ['description', 'Beschreibung', '', 191],
                    ] as [$field, $label, $placeholder, $maxlength])
                        <div class="form-group {{ $errors->has($field) ? 'has-error' : ''}}">
                            <div class="form-line">
                                <label for="{{$field}}">{{$label}}</label>
                                <input type="text" id="{{$field}}" name="{{$field}}" class="form-control" maxlength="{{$maxlength}}"
                                       placeholder="{{$placeholder}}" value="{{old($field, $alertgroup->$field)}}">
                            </div>
                            {!! $errors->first($field, '<p class="help-block">:message</p>') !!}
                        </div>
                    @endforeach

                    <div class="form-group">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" id="is_active" name="is_active" value="1" class="filled-in"
                            @checked(old('is_active', $alertgroup->is_active))>
                        <label for="is_active">Gruppe ist aktiv</label>
                        <p class="text-muted">Deaktivierte Gruppen behalten ihre Mitglieder, können aber nicht exportiert werden.</p>
                    </div>

                    <button type="submit" class="btn btn-success waves-effect">Speichern</button>
                    <a href="{{ route('alertgroup.index') }}" class="btn btn-default waves-effect">Abbrechen</a>
                </form>
            </div>
        </div>
    </div>
@endsection
