{{-- Tabelle mit auswählbaren Personen ($persons, $prefix, $empty) --}}
<table class="table table-striped">
    <thead>
    <tr>
        <th>
            <input type="checkbox" id="{{$prefix}}_all" class="filled-in select-all" @disabled($persons->isEmpty())>
            <label for="{{$prefix}}_all" title="Alle auswählen"></label>
        </th>
        <th>Status</th><th>Name</th><th>Vorname</th><th>Qualifikationen</th>
    </tr>
    </thead>
    <tbody>
    @forelse($persons as $person)
        <tr>
            <td>
                <input type="checkbox" id="{{$prefix}}_{{$person->id}}" name="member_ids[]" value="{{$person->id}}" class="filled-in">
                <label for="{{$prefix}}_{{$person->id}}"></label>
            </td>
            <td>@include('helper._status', ['status' => $person->activityStatus])</td>
            <td>{{$person->user->name}}</td>
            <td>{{$person->user->first_name}}</td>
            <td>{{$person->user->qualifications->pluck('short')->implode(', ')}}</td>
        </tr>
    @empty
        <tr><td colspan="5">{{$empty}}</td></tr>
    @endforelse
    </tbody>
</table>
