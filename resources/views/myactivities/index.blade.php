@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
    <style>
        /* on a phone every row becomes a block with the column names on the left */
        @media (max-width: 767px) {
            .table-stacked thead { display: none; }
            .table-stacked tr, .table-stacked tbody { display: block; }
            .table-stacked tr { padding: 8px 0; border-top: 1px solid #ddd; }
            .table-stacked tbody tr td:not(.hidden-xs) { display: flex; border: 0; padding: 3px 8px; overflow-wrap: anywhere; }
            .table-stacked td::before { content: attr(data-label); flex: 0 0 110px; font-weight: bold; overflow-wrap: normal; }
        }
    </style>
@endsection

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Meine Aktivitäten <small>{{isset($types['training']) ? 'Deine Dienste und Fortbildungen' : 'Deine Dienste'}}</small></h2>
            </div>
            <div class="body">
                <form method="GET" action="{{route('myactivities')}}" class="clearfix">
                    <div class="col-sm-4">
                        <label for="season">Saison</label>
                        <select name="season" id="season" class="form-control" onchange="this.form.submit()">
                            @foreach($seasons as $year => $range)
                                <option value="{{$year}}" @selected($season == $year)>{{$range['from']->format('d.m.Y')}} - {{$range['to']->copy()->subDay()->format('d.m.Y')}}</option>
                            @endforeach
                            <option value="all" @selected($season == 'all')>Alle</option>
                        </select>
                    </div>
                    @if(count($types) > 1)
                        <div class="col-sm-4">
                            <label for="type">Art</label>
                            <select name="type" id="type" class="form-control" onchange="this.form.submit()">
                                <option value="all">Alle</option>
                                @foreach($types as $key => $name)
                                    <option value="{{$key}}" @selected($type == $key)>{{$name}}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <noscript><button type="submit" class="btn btn-default">Filtern</button></noscript>
                </form>
            </div>
        </div>
    </div>

    @if($upcoming->isNotEmpty() && $past->onFirstPage())
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header bg-green">
                    <h2>Kommende <small>unabhängig von der gewählten Saison</small></h2>
                </div>
                <div class="body">
                    @include('myactivities._table', ['entries' => $upcoming])
                </div>
            </div>
        </div>
    @endif

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Bisherige</h2>
            </div>
            <div class="body">
                <p>
                    @if($type == 'all' || $type == 'service')
                        Dienste: <b>{{$totals['count']->get('service', 0)}}</b>
                        &middot; Stunden: <b>{{str_replace('.', ',', round($totals['hours'], 1))}}</b>
                        @if($totals['withoutEnd'] > 0) <small class="text-muted">(ohne {{$totals['withoutEnd']}} Dienst(e), bei denen das Ende fehlt)</small> @endif
                    @endif
                    @if(isset($types['training']) && $type == 'all') &middot; @endif
                    @if(isset($types['training']) && ($type == 'all' || $type == 'training'))
                        Fortbildungen: <b>{{$totals['count']->get('training', 0)}}</b>
                    @endif
                </p>

                @if($past->isEmpty())
                    <p>Keine Einträge in diesem Zeitraum.</p>
                @else
                    @include('myactivities._table', ['entries' => $past])
                    {{ $past->links() }}
                @endif
            </div>
        </div>
    </div>
@endsection
