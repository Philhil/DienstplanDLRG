{{-- $entries, $showSubject: Spalte mit der betroffenen Person/Gliederung --}}
<table class="table table-striped" id="activity-logs">
    <thead>
    <tr><th>Zeitpunkt</th><th>Wer</th>@if($showSubject)<th>Betrifft</th>@endif<th>Änderung</th><th>Grund</th></tr>
    </thead>
    <tbody>
    @forelse($entries as $entry)
        <tr>
            <td>{{$entry->created_at->format('d.m.Y H:i')}}</td>
            <td>{{$entry->actorName()}}</td>
            @if($showSubject)<td>{{$entry->subjectName()}}</td>@endif
            <td>
                {{$entry->actionLabel()}}
                @foreach($entry->changeLines() as $line)
                    <br><small>{{$line}}</small>
                @endforeach
            </td>
            <td>{{$entry->reason}}</td>
        </tr>
    @empty
        <tr><td colspan="{{$showSubject ? 5 : 4}}">Noch keine Änderungen</td></tr>
    @endforelse
    </tbody>
</table>
