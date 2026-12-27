@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>{{$group->exists ? 'WhatsApp-Gruppe bearbeiten' : 'WhatsApp-Gruppe anlegen'}}</h2>
            </div>
            <div class="body">
                <form action="{{ $group->exists ? route('whatsappgroup.update', $group->id) : route('whatsappgroup.store') }}" method="post">
                    @csrf
                    @if($group->exists)
                        @method('PUT')
                    @endif

                    <div class="form-group {{ $errors->has('name') ? 'has-error' : ''}}">
                        <div class="form-line">
                            <label for="name">Name *</label>
                            <input type="text" id="name" name="name" class="form-control" maxlength="100" placeholder="z. B. Wache 1" value="{{old('name', $group->name)}}">
                        </div>
                        {!! $errors->first('name', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('mode') ? 'has-error' : ''}}">
                        <label>Wer darf in die Gruppe? *</label>
                        @foreach(\App\WhatsappGroup::MODES as $mode => $label)
                            <div>
                                <input type="radio" name="mode" id="mode_{{$mode}}" value="{{$mode}}" class="with-gap" @checked(old('mode', $group->mode) === $mode)>
                                <label for="mode_{{$mode}}">{{$label}}</label>
                            </div>
                        @endforeach
                        {!! $errors->first('mode', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group">
                        <input type="hidden" name="allow_yellow" value="0">
                        <input type="checkbox" id="allow_yellow" name="allow_yellow" value="1" class="filled-in" @checked(old('allow_yellow', $group->allow_yellow))>
                        <label for="allow_yellow">Auch gelegentlich aktive Personen dürfen in die Gruppe</label>
                        <p class="text-muted">Nicht aktive und nicht freigegebene Personen dürfen nie in die Gruppe.</p>
                    </div>

                    <div class="form-group {{ $errors->has('qualification_ids.*') ? 'has-error' : ''}}">
                        <label>Nötige Qualifikation</label>
                        <p class="text-muted">Gilt nur für "{{\App\WhatsappGroup::MODES['rule']}}". Eine der ausgewählten genügt, ohne Auswahl ist keine nötig.</p>
                        @foreach($qualifications as $qualification)
                            <div>
                                <input type="checkbox" id="qualification_{{$qualification->id}}" name="qualification_ids[]" value="{{$qualification->id}}" class="filled-in"
                                    @checked(in_array($qualification->id, old('_token') ? old('qualification_ids', []) : $selected))>
                                <label for="qualification_{{$qualification->id}}">{{$qualification->name}}</label>
                            </div>
                        @endforeach
                        {!! $errors->first('qualification_ids.*', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('exceptions') ? 'has-error' : ''}}">
                        <label for="exceptions">Ausnahmen</label>
                        <p class="text-muted">Diese Nummern dürfen immer in der Gruppe bleiben. Eine je Zeile, eine Notiz ist nach einem Semikolon möglich.</p>
                        <div class="form-line">
                            <textarea id="exceptions" name="exceptions" class="form-control" rows="4" maxlength="5000" placeholder="+49 151 12345678;Hausmeister">{{old('exceptions', $group->exceptions)}}</textarea>
                        </div>
                        {!! $errors->first('exceptions', '<p class="help-block">:message</p>') !!}
                    </div>

                    <button type="submit" class="btn btn-success waves-effect">Speichern</button>
                    <a href="{{ route('whatsappgroup.index') }}" class="btn btn-default waves-effect">Abbrechen</a>
                </form>
            </div>
        </div>
    </div>
@endsection
