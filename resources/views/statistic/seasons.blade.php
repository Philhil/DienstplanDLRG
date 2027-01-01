@extends('statistic._layout')

@php
    use App\Statistic;
    $ofGroup = !empty($tagFilters['helper_tags']['chosen']);
    //these numbers are parts of "helpers", they are indented below it
    $parts = ['internal', 'external', 'unassigned', 'returning', 'first_time'];
    $rows = array_values(array_diff(array_intersect(['services', 'helpers', ...$parts, 'hours', 'per_helper', 'quota', 'optional_quota', 'new_members', 'left_members', 'trainings', 'training_participants'],
        array_keys($compared[0])), $ofGroup ? ['quota', 'optional_quota', 'left_members'] : []));
    $labels = array_column($compared, 'label');
@endphp

@section('statistic_filter')
    <div>
        <input type="checkbox" name="same_day" id="same_day" value="1" class="filled-in" @checked($sameDay) onchange="this.form.submit()">
        <label for="same_day" title="Sonst wird die laufende Saison mit ganzen Saisons verglichen">Jede Saison nur bis zum heutigen Tag</label>
    </div>
@endsection

@section('statistic')
    @foreach(['hours' => 'Helferstunden', 'helpers' => 'Helfer im Einsatz'] as $key => $title)
        <div class="col-lg-6 col-md-6 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header"><h2>{{$title}}</h2></div>
                <div class="body"><div class="stat-chart"><canvas class="season-chart" data-values="{{json_encode(array_map(fn ($season) => round($season[$key]), $compared))}}" role="img" aria-label="{{$title}} je Saison, Zahlen in der Tabelle"></canvas></div></div>
            </div>
        </div>
    @endforeach

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Alle Zahlen
                    <small>{{$sameDay ? 'Jede Saison bis zum gleichen Tag wie heute.' : 'Ganze Saisons, die laufende bis heute.'}}</small>
                </h2>
            </div>
            <div class="body table-responsive">
                <table class="table table-striped stat-table">
                    <thead>
                    <tr>
                        <th></th>
                        @foreach($compared as $season)
                            <th class="number">{{$season['label']}}{{$season['running'] && !$sameDay ? ' (bis heute)' : ''}}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($rows as $key)
                        @php [$label, $unit, $explanation] = Statistic::LABELS[$key]; @endphp
                        <tr @class(['part' => in_array($key, $parts)])>
                            <td>{{$label}} @if($explanation)<br><small class="text-muted">{{$explanation}}</small>@endif</td>
                            @foreach($compared as $season)
                                <td class="number">{{Statistic::format($season[$key], $unit)}}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('statistic_script')
    <script src="/plugins/chartjs/Chart.bundle.js"></script>
    <script>
        $('.season-chart').each(function () {
            new Chart(this, {
                type: 'bar',
                data: {labels: @json($labels), datasets: [{data: $(this).data('values'), backgroundColor: '#2a78d6', maxBarThickness: 48}]},
                options: {
                    maintainAspectRatio: false,
                    legend: {display: false},
                    tooltips: {callbacks: {label: function (item) { return Number(item.value).toLocaleString('de-DE'); }}},
                    scales: {
                        xAxes: [{gridLines: {display: false}}],
                        yAxes: [{gridLines: {color: '#eee'}, ticks: {beginAtZero: true, precision: 0, callback: function (value) { return value.toLocaleString('de-DE'); }}}]
                    }
                }
            });
        });
    </script>
@endsection
