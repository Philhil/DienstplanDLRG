@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
    <style>
        .filter-chips { display: flex; flex-wrap: wrap; gap: 8px; padding-top: 15px; }
        .filter-chip { display: inline-flex; align-items: center; min-height: 36px; padding: 4px 14px; border: 1px solid #ccc; border-radius: 18px; background-color: #fff; color: #333; }
        .filter-chip:hover, .filter-chip:focus { border-color: #777; color: #000; text-decoration: none; }
        .filter-chip.active, .filter-chip.active:hover, .filter-chip.active:focus { border-color: transparent; color: #fff; font-weight: bold; }
        .filter-chip .material-icons { margin-right: 6px; font-size: 16px; }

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
    @php($own = $user->id == Auth::id())
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    {{$own ? 'Meine Aktivitäten' : 'Aktivitäten von ' . $user->first_name . ' ' . $user->name}}
                    <small>{{$own ? 'Deine ' : ''}}{{isset($types['training']) ? 'Dienste und Fortbildungen' : 'Dienste'}}{{$own ? '' : ' in ' . Auth::user()->currentclient()->name}}</small>
                </h2>
            </div>
            <div class="body">
                <form method="GET" action="{{$url}}" class="clearfix">
                    <div class="col-sm-4">
                        <label for="season">Saison</label>
                        <select name="season" id="season" class="form-control" onchange="this.form.submit()">
                            @foreach($seasons as $year => $range)
                                <option value="{{$year}}" @selected($season == $year)>{{$range['from']->format('d.m.Y')}} - {{$range['to']->copy()->subDay()->format('d.m.Y')}}</option>
                            @endforeach
                            <option value="all" @selected($season == 'all')>Alle</option>
                        </select>
                    </div>
                    {{-- keeps the filters below when the season is changed --}}
                    <input type="hidden" name="type" value="{{$type}}">
                    @foreach($filterTags as $id)<input type="hidden" name="tags[]" value="{{$id}}">@endforeach
                    <noscript><button type="submit" class="btn btn-default">Filtern</button></noscript>
                </form>

                @if(count($types) > 1 || $tags->isNotEmpty())
                    <div class="filter-chips">
                        @if(count($types) > 1)
                            @foreach($types as $key => $name)
                                @include('myactivities._chip', ['label' => ['service' => 'Dienste', 'training' => 'Fortbildungen'][$key], 'color' => 'bg-blue-grey', 'active' => $type == $key,
                                    'query' => ['type' => $type == $key ? 'all' : $key, 'tags' => $filterTags]])
                            @endforeach
                        @endif
                        @foreach($tags as $tag)
                            @php($active = in_array($tag->id, $filterTags))
                            @include('myactivities._chip', ['label' => $tag->name . ($tag->internal ? ' (intern)' : ''), 'color' => $tag->color, 'active' => $active,
                                'query' => ['type' => $type, 'tags' => $active ? array_values(array_diff($filterTags, [$tag->id])) : [...$filterTags, $tag->id]]])
                        @endforeach
                    </div>
                @endif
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
                    @include('myactivities._table', ['entries' => $upcoming, 'showLeave' => $own && Auth::user()->currentclient()->leaveServiceAllowed])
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
                    @include('myactivities._table', ['entries' => $past, 'showLeave' => false])
                    {{ $past->links() }}
                @endif
            </div>
        </div>
    </div>
@endsection

@section('post_body')
    @include('position._leave_script')
    <script>
        $(document).on('left', '.btn-leave', function () {
            $(this).closest('tr').remove();
        });
    </script>
@endsection
