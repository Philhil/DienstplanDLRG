@extends('statistic._layout')

@php
    use App\Statistic;
    $ofGroup = !empty($tagFilters['helper_tags']['chosen']);
    //the demand of all services says nothing about a group, but that of its own services does
    $canAssess = !$ofGroup || !empty($tagFilters['tags']['chosen']);
    $assessments = [
        'train' => ['ausbilden', 'Weniger aktive Helfer als für die eingestellte Belastung nötig'],
        'motivate' => ['Plätze bleiben offen', 'Genug Helfer, aber weniger als 90 % der Pflichtplätze waren besetzt'],
        'fits' => ['passt', 'Genug Helfer, mindestens 90 % der Pflichtplätze waren besetzt'],
        'reserve' => ['Reserve', 'Mindestens doppelt so viele Helfer wie nötig'],
        'none' => ['kein Bedarf', 'Keine Pflichtplätze in den letzten 12 Monaten'],
    ];
    $order = array_flip(array_keys($assessments));
@endphp

@section('statistic_filter')
    <div class="tag-filter-select" style="max-width: 230px">
        <label for="target">Dienste je Helfer und Jahr</label>
        <input type="number" name="target" id="target" min="1" max="365" value="{{$target}}" class="form-control" title="So viele Dienste sind für einen Helfer gut machbar">
    </div>
@endsection

@section('statistic')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Bedarf und Helfer je Qualifikation
                    <small>Bedarf: Pflichtplätze der letzten 12 Monate. Helfer: {{$ofGroup ? 'aktive Helfer mit den gewählten Tags' : 'aktive Helfer'}}, Stand heute. Gerechnet mit {{$target}} Diensten je Helfer und Jahr.</small>
                </h2>
            </div>
            <div class="body table-responsive">
                <table class="table table-striped stat-table" id="staff">
                    <thead>
                    <tr>
                        <th>Qualifikation</th>
                        @if($canAssess)<th>Einschätzung</th>@endif
                        <th class="number">Pflichtplätze</th>
                        @if($canAssess)<th class="number">besetzt</th>@endif
                        <th class="number">aktive Helfer</th>
                        @if($canAssess)
                            <th class="number">benötigt</th>
                            <th class="number" title="Pflichtplätze geteilt durch aktive Helfer">Plätze je Helfer</th>
                        @endif
                        <th class="number" title="Anteil der drei Helfer mit den meisten Diensten. Ein hoher Wert ist ein Risiko, wenn jemand ausfällt.">Anteil der Top 3</th>
                        <th class="number" title="Mittlerer Abstand zwischen der Einteilung und dem Dienst">Einteilung vorher</th>
                        <th class="number">offen, nächste {{Statistic::WEEKS_AHEAD}} Wochen</th>
                        <th>nie eingeteilt</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($staff->sortBy(fn ($row) => [$order[$row->assessment], -$row->missing, -$row->required]) as $row)
                        <tr>
                            <td>{{$row->name}}</td>
                            @if($canAssess)<td>
                                <span class="stat-badge {{$row->assessment}}" title="{{$assessments[$row->assessment][1]}}">{{$assessments[$row->assessment][0]}}{{$row->missing > 0 ? ': ' . $row->missing . ' zu wenig' : ''}}</span>
                            </td>@endif
                            <td class="number">{{Statistic::format($row->required)}}</td>
                            @if($canAssess)<td class="number">{{Statistic::format($row->quota, '%')}}</td>@endif
                            <td class="number">{{$row->helpers}}</td>
                            @if($canAssess)
                                <td class="number">{{$row->needed}}</td>
                                <td class="number">{{Statistic::format($row->load, 'decimal')}}</td>
                            @endif
                            <td class="number">{{Statistic::format($row->top, '%')}} @if($row->assigned > 0)<br><small class="text-muted">von {{$row->assigned}} Eingeteilten</small>@endif</td>
                            <td class="number">{{$row->promise === null ? '–' : Statistic::format($row->promise) . ' Tage'}}</td>
                            <td class="number">{{$row->open}}</td>
                            <td>
                                @if($row->unused->isEmpty())
                                    –
                                @else
                                    <details>
                                        <summary style="display: list-item; cursor: pointer">{{$row->unused->count()}}</summary>
                                        {{$row->unused->map(fn ($user) => $user->first_name . ' ' . $user->name)->join(', ')}}
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11">Keine Qualifikationen angelegt</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <p class="text-muted">
                    @if(!$canAssess) Eine Einschätzung für die gewählten Helfer gibt es, wenn auch der Tag ihrer Dienste gewählt ist. @endif
                    @foreach($canAssess ? $assessments : [] as $key => [$name, $explanation]) <span class="stat-badge {{$key}}">{{$name}}</span> {{$explanation}}. @endforeach
                    Wer mehrere Qualifikationen hat, zählt bei jeder.
                </p>
            </div>
        </div>
    </div>

    <div class="col-lg-7 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header"><h2>Pflichtplätze je Monat <small>Wann bleiben Plätze offen? Bis heute.</small></h2></div>
            <div class="body"><div class="stat-chart"><canvas id="months" role="img" aria-label="Besetzte und offen gebliebene Pflichtplätze der letzten 12 Monate"></canvas></div></div>
        </div>
    </div>

    <div class="col-lg-5 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header"><h2>Pflichtplätze je Wochentag <small>Letzte 12 Monate</small></h2></div>
            <div class="body table-responsive">
                <table class="table table-striped stat-table">
                    <thead><tr><th>Tag</th><th class="number">besetzt</th><th class="number">offen geblieben</th><th class="number">Quote</th></tr></thead>
                    <tbody>
                    @forelse($weekdays as $day)
                        <tr><td>{{$day->name}}</td><td class="number">{{$day->filled}}</td><td class="number">{{$day->open}}</td><td class="number">{{Statistic::format($day->quota, '%')}}</td></tr>
                    @empty
                        <tr><td colspan="4">Keine Pflichtplätze in diesem Zeitraum</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header"><h2>Offene Pflichtplätze der nächsten {{Statistic::WEEKS_AHEAD}} Wochen</h2></div>
            <div class="body table-responsive">
                @if($gaps->isEmpty())
                    <p>Alle Pflichtplätze sind besetzt.</p>
                @else
                    <table class="table table-striped stat-table">
                        <thead><tr><th>Dienst</th><th>Offen</th><th class="number" title="Offene Pflichtplätze, für die sich schon jemand gemeldet hat">mit Meldung</th><th class="number" title="Aktive Helfer, die für diesen Tag eine Abwesenheit eingetragen haben">abwesende Helfer</th></tr></thead>
                        <tbody>
                        @foreach($gaps as $gap)
                            <tr>
                                <td>{{$gap->date->isoFormat('ddd DD.MM.YY H:mm')}} Uhr<br><small class="text-muted">{{$gap->title}}</small></td>
                                <td>{{$gap->open->map(fn ($number, $name) => $number . ' × ' . $name)->join(', ')}}</td>
                                <td class="number">{{$gap->applied}}</td>
                                <td class="number">{{$gap->absent}}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
@endsection

@section('statistic_script')
    <script src="/plugins/chartjs/Chart.bundle.js"></script>
    <script>
        new Chart(document.getElementById('months'), {
            type: 'bar',
            data: {
                labels: @json($months->pluck('name')),
                datasets: [
                    {label: 'besetzt', data: @json($months->pluck('filled')), backgroundColor: '#2a78d6', borderColor: '#fff', borderWidth: {top: 2}, maxBarThickness: 36},
                    {label: 'offen geblieben', data: @json($months->pluck('open')), backgroundColor: '#eb6834', maxBarThickness: 36}
                ]
            },
            options: {
                maintainAspectRatio: false,
                tooltips: {mode: 'index', intersect: false},
                scales: {
                    xAxes: [{stacked: true, gridLines: {display: false}}],
                    yAxes: [{stacked: true, gridLines: {color: '#eee'}, ticks: {beginAtZero: true, precision: 0}}]
                }
            }
        });
    </script>
@endsection
