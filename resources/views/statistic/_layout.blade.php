{{-- frame of all parts of the statistic: title, parts, filters. The part itself is in the section "statistic" --}}
@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
    <style>
        .stat-tabs { display: flex; flex-wrap: wrap; gap: 4px 24px; border-bottom: 1px solid #ddd; margin-bottom: 20px; }
        .stat-tabs a { padding: 10px 0; border-bottom: 3px solid transparent; color: #555; }
        .stat-tabs a:hover, .stat-tabs a:focus { color: #000; text-decoration: none; border-color: #ccc; }
        .stat-tabs a.active { color: #000; font-weight: bold; border-color: #2a78d6; }
        .stat-filter { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; margin: 0; }
        .stat-filter .tag-filter-select > label { display: block; }
        .stat-filter .stat-dates { display: flex; align-items: center; gap: 8px; }
        .stat-filter .stat-dates[hidden] { display: none; }
        .stat-filter .stat-dates input { width: 110px; height: 36px; padding: 0 10px; border: 1px solid #ccc; border-radius: 4px; }
        .stat-filter input.form-control { height: 38px; }
        .stat-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; }
        .stat-tile { padding: 14px 16px; border: 1px solid #ddd; border-radius: 6px; }
        .stat-tile .value { font-size: 30px; line-height: 1.3; color: #222; }
        .stat-tile small { display: block; color: #666; }
        .stat-table td.number, .stat-table th.number { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .stat-table tr.part td:first-child { padding-left: 36px; box-shadow: inset 20px 0 0 #fff, inset 23px 0 0 #2a78d6; }
        .stat-chart { position: relative; height: 260px; }
        .stat-badge { display: inline-block; padding: 2px 8px; border-radius: 4px; border: 1px solid #bbb; color: #333; white-space: nowrap; }
        .stat-badge.train { border-color: #b3261e; background-color: #fdecea; color: #8c1d18; font-weight: bold; }
        .stat-badge.motivate { border-color: #b26a00; background-color: #fff4e0; color: #7a4800; }
        .stat-badge.reserve { border-color: #2a78d6; background-color: #eaf2fc; color: #1d4f8f; }
    </style>
    @yield('statistic_head')
@endsection

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Statistik <small>{{$views[$view][1]}}</small></h2>
            </div>
            <div class="body">
                <nav class="stat-tabs" aria-label="Bereiche der Statistik">
                    @foreach($views as $key => [$name, $question])
                        <a href="{{route('statistic', ['view' => $key] + $query)}}" title="{{$question}}" @class(['active' => $key == $view]) @if($key == $view) aria-current="page" @endif>{{$name}}</a>
                    @endforeach
                </nav>

                @php $hasPeriod = in_array($view, ['overview', 'helpers']); @endphp
                <form method="GET" action="{{route('statistic')}}" class="tag-filter stat-filter">
                    <input type="hidden" name="view" value="{{$view}}">
                    @if($hasPeriod)
                        <div class="tag-filter-select">
                            <label for="season">Zeitraum</label>
                            <select name="season" id="season" class="form-control">
                                @foreach($seasons as $year => $season)
                                    <option value="{{$year}}" @selected($period['season'] == $year)>{{$season['label']}}</option>
                                @endforeach
                                <option value="custom" @selected(!$period['season'])>Eigener Zeitraum</option>
                            </select>
                        </div>
                        <div class="stat-dates" @if($period['season']) hidden @endif>
                            <input type="text" name="from" aria-label="Von" placeholder="TT.MM.JJJJ" value="{{$period['from']->format('d.m.Y')}}" @disabled($period['season'])>
                            bis
                            <input type="text" name="to" aria-label="Bis" placeholder="TT.MM.JJJJ" value="{{$period['to']->copy()->subDay()->format('d.m.Y')}}" @disabled($period['season'])>
                        </div>
                    @elseif($period['season'])
                        <input type="hidden" name="season" value="{{$period['season']}}">
                    @else
                        <input type="hidden" name="from" value="{{$query['from']}}"><input type="hidden" name="to" value="{{$query['to']}}">
                    @endif
                    @yield('statistic_filter')
                    @foreach($tagFilters as $name => $filter)
                        @if($filter['tags']->isNotEmpty())
                            <div class="tag-filter-select">
                                <label for="{{$name}}">{{$filter['label']}}</label>
                                @include('tag._select', ['name' => $name, 'selectId' => $name, 'tags' => $filter['tags'], 'selected' => $filter['chosen']])
                            </div>
                        @endif
                    @endforeach
                    <button type="submit" class="btn btn-primary waves-effect"><i class="material-icons">filter_list</i><span>Anzeigen</span></button>
                    @if($tagFilters['tags']['chosen'] || $tagFilters['helper_tags']['chosen'])
                        <a href="{{route('statistic', \Illuminate\Support\Arr::except($query, ['tags', 'helper_tags']))}}" class="btn btn-default waves-effect"><i class="material-icons">clear</i><span>Ohne Tags</span></a>
                    @endif
                </form>
            </div>
        </div>
    </div>

    @yield('statistic')
@endsection

@section('post_body')
    <script>
        $('#season').on('change', function () {
            var custom = this.value === 'custom';
            $('.stat-dates').prop('hidden', !custom).find('input').prop('disabled', !custom);
            if (!custom) {
                this.form.submit();
            }
        });
    </script>
    @yield('statistic_script')
@endsection
