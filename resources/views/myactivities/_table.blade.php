<table class="table table-striped table-stacked">
    <thead>
    <tr>
        <th>Datum</th>
        <th>Art</th>
        <th>Bezeichnung / Ort</th>
        <th>Position</th>
        @if($showCredits)<th>Punkte</th>@endif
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
                <div>
                    {{$entry['qualification'] ?? '-'}}
                    @if($entry['type'] == 'service' && $entry['date'] >= \Carbon\Carbon::today()) @include('position._leave', ['position' => $entry['position']]) @include('position._leave_hint', ['position' => $entry['position']]) @endif
                </div>
            </td>
            @if($showCredits)<td data-label="Punkte" @class(['hidden-xs' => !isset($entry['credits'])])>{{isset($entry['credits']) ? str_replace('.', ',', $entry['credits']) : '-'}}</td>@endif
        </tr>
    @endforeach
    </tbody>
</table>
