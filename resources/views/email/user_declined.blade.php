Hallo {{$firstName}},
<br>
deine Anfrage für die Gliederung {{$client->name}} im <a href="{{ route('login') }}">Dienstplan Portal</a> wurde abgelehnt.
@if($reason)
<br><br>
Grund: {{$reason}}
@endif
<br><br>
@if($isDeleted)
Dein Konto wurde gelöscht, weil es zu keiner anderen Gliederung gehört. Hast du dich bei der falschen Gliederung registriert? Dann <a href="{{ route('register') }}">registriere dich neu</a> und wähle dort die richtige aus.
@else
Dein Konto bleibt bestehen.
@if($canLogin)
Du kannst dich anmelden und eine neue Anfrage stellen, auch für eine andere Gliederung.
@endif
@endif
<br><br>
Viele Grüße,<br>
{{$declinedBy}}
