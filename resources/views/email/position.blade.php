Hallo {{$position->user->first_name}},
<br>
Du wurdest soeben für den Dienst am <b>{{$position->service->date->isoFormat('ddd  DD.MM.YY H:mm')}} Uhr @if(!empty($position->service->dateEnd)) - {{$position->service->dateEnd->isoFormat('DD.MM.YY H:mm')}} Uhr @endif</b> @if(!empty($position->service->comment))({{$position->service->comment}})@endif als {{$position->qualification->name}} zugeteilt.

<br><br>
Bisher sind mit Dir eingetragen:<br>
<table>
    <tbody>
    @foreach($servicepositions as $pos)
        <tr>
            <td>{{$pos->qualification->name}}:</td>
            <td>{{$pos->user->first_name}} {{$pos->user->name}}</td>
            <td>@if(!empty($pos->comment))({{$pos->comment}})@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>

<br><br>
Viele Grüße,<br>
@if(isset($authorizedby)){{$authorizedby->first_name}}@endif
<br><br>
@if(!is_null($serviceInformation))
P.S. @if(isset($informedby)){{ $informedby->first_name }} {{ $informedby->name }} hat zu deinem Dienst schon Informationen zur Verfügung gestellt:@else Zu deinem Dienst gibt es schon Informationen:@endif
<br>

{!! html_entity_decode($serviceInformation->content) !!}

@endif