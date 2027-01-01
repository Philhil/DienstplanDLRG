{{-- $entries, $showSubject: Spalte mit der betroffenen Person. Die Gliederung ist immer klar, dann steht dort, was passiert ist. --}}
<table class="table table-striped" id="activity-logs">
    <thead>
    <tr><th>Zeitpunkt</th><th>Wer</th>@if($showSubject)<th>Betrifft</th>@endif<th>Änderung</th><th>Grund</th></tr>
    </thead>
    <tbody>
    @forelse($entries as $entry)
        @php $isAboutClient = $showSubject && $entry->subject_type === 'client'; @endphp
        <tr>
            <td>{{$entry->created_at->format('d.m.Y H:i')}}</td>
            <td>{{$entry->actorName()}}</td>
            @if($showSubject)<td>{{$isAboutClient ? $entry->actionLabel() : $entry->subjectName()}}</td>@endif
            <td>
                @if(!$isAboutClient){{$entry->actionLabel()}}@endif
                @foreach($entry->changeLines() as $line)
                    <div><small>{{$line}}</small></div>
                @endforeach
            </td>
            <td>{{$entry->reason}}</td>
        </tr>
    @empty
        <tr><td colspan="{{$showSubject ? 5 : 4}}">Noch keine Änderungen</td></tr>
    @endforelse
    </tbody>
</table>
