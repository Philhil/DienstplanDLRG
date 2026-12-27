@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Ergebnis: {{$group->name}}
                    <small>Datei: {{$filename}}, {{count($participants)}} Teilnehmer</small>
                </h2>
            </div>
            <div class="body">
                <p><b>Wer darf rein:</b> @include('whatsappgroup._rule')</p>
                <p>
                    {{$check->ok}} Teilnehmer passen, {{$check->exceptions}} sind Ausnahmen.
                    Bitte prüfen, ob Datei und Gruppe zusammengehören. In WhatsApp wurde nichts geändert.
                </p>
                <a href="{{ route('whatsappgroup.show', $group->id) }}" class="btn btn-default waves-effect">Zurück</a>
            </div>
        </div>
    </div>

    @foreach([
        ['Muss raus', $check->remove, 'Niemand muss entfernt werden', true],
        ['Muss rein', $check->add, 'Es fehlt niemand', false],
        ['Bitte prüfen', $check->review, 'Keine unklaren Fälle', true],
    ] as [$title, $rows, $empty, $withReason])
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header"><h2>{{$title}} ({{count($rows)}})</h2></div>
                <div class="body table-responsive">
                    @if(empty($rows))
                        {{$empty}}
                    @else
                        <table class="table table-striped">
                            <thead>
                            <tr><th>Name</th><th>Nummer</th>@if($withReason)<th>Grund</th>@endif</tr>
                            </thead>
                            <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td>{{$row['name'] ?: '(ohne Namen)'}}</td>
                                    <td>{{$row['number'] ?: '-'}}</td>
                                    @if($withReason)<td>{{$row['reason']}}</td>@endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
@endsection
