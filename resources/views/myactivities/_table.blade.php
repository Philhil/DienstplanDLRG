{{-- $showLeave: small button to leave a service instead of the points --}}
<table class="table table-striped table-stacked">
    <thead>
    <tr>
        <th>Datum</th>
        <th>Art</th>
        <th>Bezeichnung / Ort</th>
        <th>Position</th>
        @if($showLeave)
            <th><span class="sr-only">Austragen</span></th>
        @elseif($showCredits)
            <th>Punkte</th>
        @endif
    </tr>
    </thead>
    <tbody>
    @foreach($entries as $entry)
        <tr>
            <td data-label="Datum">
                {{$entry['date']->isoFormat('ddd DD.MM.YY H:mm')}}
                @if(!empty($entry['dateEnd'])) - {{$entry['dateEnd']->isoFormat($entry['dateEnd']->isSameDay($entry['date']) ? 'H:mm' : 'ddd DD.MM.YY H:mm')}} @endif Uhr
            </td>
            <td data-label="Art">{{$types[$entry['type']]}}</td>
            <td data-label="Bezeichnung">
                <div>
                    {{$entry['title'] ?: (empty($entry['location']) ? '-' : '')}}
                    @if(!empty($entry['location'])) <small class="text-muted">{{$entry['location']}}</small> @endif
                    @include('tag._labels', ['tags' => $entry['tags']])
                </div>
            </td>
            <td data-label="Position">
                {{$entry['qualification'] ?? '-'}}
            </td>
            @if($showLeave)
                @php($canLeave = $entry['type'] == 'service' && $entry['position']->canBeLeftBy(Auth::user()))
                <td data-label="Austragen" @class(['hidden-xs' => !$canLeave])>
                    @if($canLeave)
                        <div class="pull-right">@include('position._leave', ['position' => $entry['position']])</div>
                    @endif
                </td>
            @elseif($showCredits)
                <td data-label="Punkte" @class(['hidden-xs' => !isset($entry['credits'])])>{{isset($entry['credits']) ? str_replace('.', ',', $entry['credits']) : '-'}}</td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
