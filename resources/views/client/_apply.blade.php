{{-- All clients with the request or membership of the user --}}
<table class="table table-striped">
    <thead>
    <tr>
        <th></th>
        <th>Name</th>
        <th>Aktion</th>
    </tr>
    </thead>
    <tbody>

    @foreach($clients as $client)
        <tr>
            <td>
                @if(count($client->client_authuser) > 0 && $client->client_authuser[0]->approved == 1)<i class="material-icons bg-success">check</i>@endif
                @if(count($client->client_authuser) > 0 && $client->client_authuser[0]->approved == 0 && !$client->client_authuser[0]->isBlocked())<i class="material-icons">question_answer</i>@endif
            </td>
            <td>{{$client->name}}</td>
            <td>
                @if(count($client->client_authuser) <= 0)
                <form method="POST" action="/client/{{$client->id}}/apply" style="display:inline-block">
                    @csrf
                    <button type="submit" class="btn btn-success waves-effect" title="Aufnahme beantragen" aria-label="Aufnahme in {{$client->name}} beantragen">
                        <i class="material-icons">add_box</i>
                    </button>
                </form>
                @elseif($client->client_authuser[0]->isBlocked())
                    Gesperrt
                @elseif($client->client_authuser[0]->approved == 0)
                    <form method="POST" action="/client/{{$client->id}}/apply/revert" style="display:inline-block">
                        @csrf
                        <button type="submit" class="btn btn-danger waves-effect" title="Antrag zurückziehen" aria-label="Antrag für {{$client->name}} zurückziehen">
                            <i class="material-icons">backspace</i>
                        </button>
                    </form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
