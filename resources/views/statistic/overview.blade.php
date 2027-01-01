@extends('statistic._layout')

@php
    use App\Http\Controllers\StatisticController;
    use App\Statistic;
    $ofGroup = !empty($tagFilters['helper_tags']['chosen']);
    //the quotas do not belong to a group of helpers, and removed members have no tags any more
    $tiles = array_diff(array_intersect(array_keys(Statistic::LABELS), array_keys($numbers)), $ofGroup ? ['quota', 'optional_quota', 'left_members'] : [], $numbers['unassigned'] ? [] : ['unassigned']);
    $isFiltered = $ofGroup || !empty($tagFilters['tags']['chosen']);
@endphp

@section('statistic')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    {{$period['label']}}
                    <small>
                        {{$period['running'] ? 'Nur bereits vergangene Dienste, Stand ' . now()->format('d.m.Y') . '.' : ''}}
                        {{$previous ? 'Vergleich: gleiche Tage ein Jahr vorher.' : 'Aus dem Jahr davor gibt es keine Dienste zum Vergleich.'}}
                    </small>
                </h2>
            </div>
            <div class="body">
                <div class="stat-tiles">
                    @foreach($tiles as $key)
                        @php
                            [$label, $unit, $explanation] = Statistic::LABELS[$key];
                            $change = $previous ? StatisticController::change($numbers[$key], $previous[$key], $unit) : null;
                        @endphp
                        <div class="stat-tile" @if($explanation) title="{{$explanation}}" @endif>
                            {{$label}}
                            <div class="value">{{Statistic::format($numbers[$key], $unit)}}</div>
                            @if(in_array($key, ['internal', 'external', 'unassigned']) && $numbers['helpers']) <small>{{Statistic::format($numbers[$key] / $numbers['helpers'], '%')}} der Helfer im Einsatz</small> @endif
                            @if($key == 'quota') <small>{{$numbers['required_filled']}} von {{$numbers['required']}}</small> @endif
                            @if($key == 'optional_quota') <small>{{$numbers['optional_filled']}} von {{$numbers['optional']}}</small> @endif
                            @if($change) <small>{{$change}} (vorher {{Statistic::format($previous[$key], $unit)}})</small> @endif
                        </div>
                    @endforeach
                </div>
                @if($numbers['without_end'] > 0)
                    <p class="m-t-15 text-muted">Bei {{$numbers['without_end']}} Dienst(en) fehlt das Ende, ihre Stunden sind nicht enthalten.</p>
                @endif
                @if($planned && !$ofGroup && $planned['services'] > 0)
                    <p class="m-t-15">Noch geplant in diesem Zeitraum: <b>{{$planned['services']}}</b> Dienst(e), darin <b>{{$planned['open']}}</b> offene Pflichtplätze.</p>
                @endif
            </div>
        </div>
    </div>

    @foreach([['Nach Tags der Dienste', $eventTags, 'Ein Dienst mit zwei Tags zählt bei beiden.'], ['Nach Tags der Helfer', $helperTags, 'Wer zwei Tags hat, zählt bei beiden. Es gelten die Tags von heute.']] as [$title, $rows, $hint])
        @if($rows->isNotEmpty())
            <div class="col-lg-6 col-md-12 col-sm-12 col-xs-12">
                <div class="card">
                    <div class="header"><h2>{{$title}} <small>{{$hint}}</small></h2></div>
                    <div class="body table-responsive">
                        <table class="table table-striped stat-table">
                            <thead><tr><th>Tag</th><th class="number">Dienste</th><th class="number">Helfer</th><th class="number">Stunden</th></tr></thead>
                            <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td>@include('tag._labels', ['tags' => [$row->tag]])</td>
                                    <td class="number">{{Statistic::format($row->services)}}</td>
                                    <td class="number">{{Statistic::format($row->helpers)}}</td>
                                    <td class="number">{{Statistic::format($row->hours)}}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    @endforeach

    @if(!$isFiltered)
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <p class="text-muted">
                Heute <b>{{Statistic::format($total['active'])}}</b> aktive Helfer.
                Seit Beginn: <b>{{Statistic::format($total['services'])}}</b> Dienste{{$total['trainings'] === null ? '' : ','}}
                @if($total['trainings'] !== null) <b>{{Statistic::format($total['trainings'])}}</b> Fortbildungen @endif
                und <b>{{Statistic::format($total['news'])}}</b> Nachrichten.
            </p>
        </div>
    @endif
@endsection
