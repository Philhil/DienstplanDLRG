<!DOCTYPE html>
<html>
<head>
    <title>Dienstplan {{$client->name}}</title>
</head>
<body>
<h1>Dienstplan {{$client->name}}</h1>
<p>Hallo zusammen,</p>
@if($content == 'open')
<p>Im Anhang die Dienste mit offenen Positionen.</p>
@elseif($content == 'open_required')
<p>Im Anhang die Dienste mit offenen Pflicht-Positionen.</p>
@else
<p>Im Anhang der aktuelle Dienstplan.</p>
@endif
<p>&nbsp;</p>
<p>Viele Gr&uuml;&szlig;e,</p>
<p><a href="https://dlrgdienstplan.de/">https://dlrgdienstplan.de</a></p>
</body>
</html>