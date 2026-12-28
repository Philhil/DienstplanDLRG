@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
@endsection

@section('content')
    <div class="row clearfix">
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header">
                    <h2>
                        Änderungsprotokoll - {{$client->name}}
                        <small>Einträge bleiben dauerhaft erhalten. Wird ein Benutzer gelöscht, werden die Einträge über ihn nach einem Jahr entfernt.</small>
                    </h2>
                </div>
                <div class="body">
                    <form action="{{ route('activitylog.index') }}" method="get">
                        <div class="row clearfix">
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="action">Änderung</label>
                                <select id="action" name="action" class="form-control show-tick">
                                    <option value="">Alle</option>
                                    @foreach(\App\ActivityLog::ACTION_LABELS as $action => $label)
                                        <option value="{{$action}}" @selected($filter['action'] === $action)>{{$label}}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="person">Betroffene Person</label>
                                <select id="person" name="person" class="form-control show-tick">
                                    <option value="">Alle</option>
                                    @foreach($persons as $id => $name)
                                        <option value="{{$id}}" @selected($filter['person'] == $id)>{{$name}}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <button type="submit" class="btn btn-primary waves-effect m-t-25"><i class="material-icons">filter_list</i> filtern</button>
                                <a href="{{ route('activitylog.index') }}" class="btn btn-default waves-effect m-t-25">zurücksetzen</a>
                            </div>
                        </div>
                    </form>

                    <div class="table-responsive">
                        @include('activitylog._table', ['showSubject' => true])
                    </div>
                    {{ $entries->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection
