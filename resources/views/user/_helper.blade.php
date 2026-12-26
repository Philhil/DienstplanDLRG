{{-- Einsatzstatus + Herkunft + Historie in der aktuellen Gliederung --}}
<div class="row clearfix">
    <div class="col-lg-6 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Einsatzstatus und Herkunft in "{{Auth::user()->currentclient()->name}}"</h2>
            </div>
            <div class="body">
                <form action="{{ route('helper.update', $user->id) }}" method="post">
                    @csrf
                    @method('PUT')

                    <div class="form-group {{ $errors->has('activityStatus') ? 'has-error' : ''}}">
                        <label>Status *</label>
                        @foreach(\App\Client_user::STATUS_LABELS as $status => $label)
                            <div>
                                <input type="radio" name="activityStatus" id="status_{{$status}}" value="{{$status}}" class="with-gap"
                                    @checked(old('activityStatus', $client_user->activityStatus) === $status)>
                                <label for="status_{{$status}}">{{$label}} - {{\App\Client_user::STATUS_DESCRIPTIONS[$status]}}</label>
                            </div>
                        @endforeach
                        {!! $errors->first('activityStatus', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('reason') ? 'has-error' : ''}}">
                        <div class="form-line">
                            <label for="reason">Grund (Pflicht bei Statusänderung)</label>
                            <input type="text" id="reason" name="reason" class="form-control" maxlength="191" value="{{old('reason')}}">
                        </div>
                        {!! $errors->first('reason', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('helperOriginType') ? 'has-error' : ''}}">
                        <label>Herkunftstyp *</label>
                        <div>
                            @foreach(\App\Client_user::ORIGIN_LABELS as $type => $label)
                                <input type="radio" name="helperOriginType" id="origin_{{$type}}" value="{{$type}}" class="with-gap"
                                    @checked(old('helperOriginType', $client_user->helperOriginType) === $type)>
                                <label for="origin_{{$type}}" class="m-r-20">{{$label}}</label>
                            @endforeach
                        </div>
                        {!! $errors->first('helperOriginType', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('helperOriginName') ? 'has-error' : ''}}">
                        <div class="form-line">
                            <label for="helperOriginName">Herkunfts-Gliederung *</label>
                            <input type="text" id="helperOriginName" name="helperOriginName" class="form-control" maxlength="191"
                                   placeholder="z. B. OG Vaihingen" list="origin_names" autocomplete="off"
                                   value="{{old('helperOriginName', $client_user->helperOriginName)}}">
                            <datalist id="origin_names">
                                @foreach($origin_names as $origin_name)
                                    <option value="{{$origin_name}}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        {!! $errors->first('helperOriginName', '<p class="help-block">:message</p>') !!}
                    </div>

                    <div class="form-group {{ $errors->has('helperOriginContact') ? 'has-error' : ''}}">
                        <div class="form-line">
                            <label for="helperOriginContact">Ansprechpartner (nur bei extern)</label>
                            <input type="text" id="helperOriginContact" name="helperOriginContact" class="form-control" maxlength="191"
                                   value="{{old('helperOriginContact', $client_user->helperOriginContact)}}">
                        </div>
                        {!! $errors->first('helperOriginContact', '<p class="help-block">:message</p>') !!}
                    </div>

                    <button type="submit" class="btn btn-success waves-effect">Status und Herkunft speichern</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header"><h2>Änderungshistorie</h2></div>
            <div class="body table-responsive">
                <table class="table table-striped" id="helper-logs">
                    <thead>
                    <tr><th>Zeitpunkt</th><th>Admin</th><th>Änderung</th><th>Grund</th></tr>
                    </thead>
                    <tbody>
                    @forelse($helper_logs as $log)
                        <tr>
                            <td>{{$log->created_at->format('d.m.Y H:i')}}</td>
                            <td>{{optional($log->changedBy)->first_name}} {{optional($log->changedBy)->name}}</td>
                            <td>{{\App\HelperLog::TYPES[$log->type]}}: {{$log->old_value}} &rarr; {{$log->new_value}}</td>
                            <td>{{$log->reason}}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Noch keine Änderungen</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
