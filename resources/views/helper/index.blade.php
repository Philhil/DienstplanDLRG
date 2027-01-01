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
                        Helferübersicht - {{$client->name}}
                        <small>Stand {{\Carbon\Carbon::now()->format('d.m.Y')}}. Gezählt werden nur freigegebene Benutzer dieser Gliederung.</small>
                    </h2>
                </div>
                <div class="body">
                    <form action="{{ route('helper.index') }}" method="get">
                        <div class="row clearfix">
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="origin_type">Herkunftstyp</label>
                                <select id="origin_type" name="origin_type" class="form-control show-tick">
                                    <option value="">Alle</option>
                                    @foreach(\App\Client_user::ORIGIN_LABELS as $type => $label)
                                        <option value="{{$type}}" @selected($filter['origin_type'] === $type)>{{$label}}</option>
                                    @endforeach
                                    <option value="unknown" @selected($filter['origin_type'] === 'unknown')>{{\App\Client_user::ORIGIN_UNKNOWN_LABEL}}</option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="origin">Herkunfts-Gliederung</label>
                                <select id="origin" name="origin" class="form-control show-tick">
                                    <option value="">Alle</option>
                                    @foreach($origin_names as $origin_name)
                                        <option value="{{$origin_name}}" @selected($filter['origin'] === $origin_name)>{{$origin_name}}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <button type="submit" class="btn btn-primary waves-effect m-t-25"><i class="material-icons">filter_list</i> filtern</button>
                                <a href="{{ route('helper.index') }}" class="btn btn-default waves-effect m-t-25">zurücksetzen</a>
                            </div>
                        </div>
                    </form>

                    <div class="row clearfix">
                        @foreach([
                            ['aktiv', $status_counts['green'], 'bg-green', 'check_circle'],
                            ['gelegentlich aktiv', $status_counts['yellow'], 'bg-amber', 'schedule'],
                            ['nicht aktiv', $status_counts['red'], 'bg-red', 'block'],
                            ['intern', $origin_type_counts['internal'], 'bg-indigo', 'home'],
                            ['extern', $origin_type_counts['external'], 'bg-blue-grey', 'directions'],
                            ['ohne Herkunft', $origin_type_counts['unknown'], 'bg-grey', 'help_outline'],
                        ] as [$title, $number, $color, $icon])
                            <div class="col-lg-2 col-md-4 col-sm-4 col-xs-12">
                                <div class="info-box-4 {{$color}}">
                                    <div class="icon">
                                        <i class="material-icons">{{$icon}}</i>
                                    </div>
                                    <div class="content">
                                        <div class="text">{{$title}}</div>
                                        <div class="number">{{$number}}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-muted">Herkunft und die folgenden Auswertungen zählen nur Personen, die aktiv oder gelegentlich aktiv sind. Wer nicht aktiv ist, bleibt gespeichert.</p>
                </div>
            </div>
        </div>
    </div>

    @include('helper._open')

    <div class="row clearfix">
        <div class="col-lg-6 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header"><h2>Helfer nach Qualifikation</h2></div>
                <div class="body table-responsive">
                    <table class="table table-striped" id="helper-qualifications">
                        <thead>
                        <tr><th>Qualifikation</th><th>aktiv</th><th>gelegentlich aktiv</th><th>Summe</th><th>davon extern</th></tr>
                        </thead>
                        <tbody>
                        @forelse($qualifications as $qualification)
                            <tr>
                                <td>{{$qualification->name}}</td>
                                <td>{{$qualification->counts['green']}}</td>
                                <td>{{$qualification->counts['yellow']}}</td>
                                <td>{{$qualification->total}}</td>
                                <td>{{$qualification->external}}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">Keine Qualifikationen angelegt</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header"><h2>Helfer nach Herkunfts-Gliederung</h2></div>
                <div class="body table-responsive">
                    <table class="table table-striped" id="helper-origins">
                        <thead>
                        <tr><th>Herkunfts-Gliederung</th><th>aktiv</th><th>gelegentlich aktiv</th><th>Summe</th></tr>
                        </thead>
                        <tbody>
                        @forelse($origins as $origin)
                            <tr>
                                <td>{{$origin->name}} @if($origin->external)(extern)@endif</td>
                                <td>{{$origin->counts['green']}}</td>
                                <td>{{$origin->counts['yellow']}}</td>
                                <td>{{$origin->total}}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">Keine Helfer gefunden</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row clearfix">
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header">
                    <h2>
                        CSV-Export
                        <small>Enthält Name, Handynummer, Status, Herkunft{{$showTags ? ', Qualifikationen und Tags (auch interne)' : ' und Qualifikationen'}}. Der Herkunftsfilter von oben wird übernommen, jeder Export wird protokolliert.</small>
                    </h2>
                </div>
                <div class="body">
                    <form action="{{ route('helper.export') }}" method="post">
                        @csrf
                        <input type="hidden" name="origin_type" value="{{$filter['origin_type']}}">
                        <input type="hidden" name="origin" value="{{$filter['origin']}}">
                        <div class="row clearfix">
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="include_yellow">Umfang</label>
                                <select id="include_yellow" name="include_yellow" class="form-control show-tick">
                                    <option value="0">nur aktiv</option>
                                    <option value="1">aktiv + gelegentlich aktiv</option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <label for="qualification_id">Qualifikation</label>
                                <select id="qualification_id" name="qualification_id" class="form-control show-tick">
                                    <option value="">Alle</option>
                                    @foreach($client->Qualifications()->get() as $qualification)
                                        <option value="{{$qualification->id}}">{{$qualification->name}}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if($showTags && \App\Tag::selectable()->exists())
                                <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                    <label for="export_tags">Tags (mindestens einer)</label>
                                    @include('tag._select', ['selected' => [], 'selectId' => 'export_tags'])
                                </div>
                            @endif
                            <div class="col-lg-3 col-md-4 col-sm-4 col-xs-12">
                                <button type="submit" class="btn btn-success waves-effect m-t-25"><i class="material-icons">file_download</i> Export erstellen</button>
                            </div>
                        </div>
                    </form>
                    @if($last_export)
                        <p class="text-muted">
                            Letzter Export: {{$last_export->created_at->format('d.m.Y H:i')}},
                            {{$last_export->actorName()}},
                            {{$last_export->changes['export']['new']}}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@section('post_body')
    <script>
        $(function () {
            function update() {
                var boxes = $('.helper-select');
                $('.helper-action').prop('disabled', boxes.filter(':checked').length === 0);
                $('#helper-all').prop('checked', boxes.length > 0 && boxes.not(':checked').length === 0);
            }

            $('#helper-all').on('change', function () {
                $('.helper-select').prop('checked', this.checked);
                update();
            });
            $('.helper-select').on('change', update);
            //Enter in a text field would use the first button of the form, not the one below the field
            $('.helper-action-group input').on('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    $(this).closest('.helper-action-group').find('.helper-action').first().trigger('click');
                }
            });
            update();
            if ($('#helper-open-errors').length) {
                location.hash = 'helper-open';
            }
        });
    </script>
@endsection
