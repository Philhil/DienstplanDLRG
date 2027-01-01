@extends('_layouts.base')

@section('head')
    <!-- Login Page Css -->
    <link href="/css/login.css" rel="stylesheet">
@endsection

@section('body')
    <body class="login-background">
    <div class="login-page">
        <div class="login-box">
            <div class="logo card-header">
                <a href="/"><b>Dienstplan</b></a>
                <small>Online</small>
            </div>
            <div class="card">
                <div class="body">
                    <div class="msg"><b>{{ $client->name }}</b> möchte auf den Dienstplan zugreifen</div>

                    <p>Angemeldet als {{ $user->email }}<br>
                        Gliederung: <b>{{ $user->currentclient()->name }}</b></p>

                    <p>Die Anwendung darf mit deinen Rechten als Admin:</p>
                    <ul>
                        <li>Dienste, Fortbildungen, Positionen, Qualifikationen und Tags lesen, auch Orte, Bemerkungen und Beschreibungen, aber keine Daten von Nutzern</li>
                        <li>Dienste und Fortbildungen anlegen, bei Diensten Positionen ergänzen und ändern</li>
                        <li>Termine im Kalender anlegen</li>
                        <li>News anlegen, sie gehen sofort als Mail an die Mitglieder</li>
                    </ul>
                    <p>Sie kann nichts löschen und niemanden einteilen. Wechselst du im Dienstplan die Gliederung, gilt der Zugriff für die neue.</p>

                    <p>Danach geht es weiter zu
                        <b style="word-break: break-all;">{{ parse_url($request->query('redirect_uri') ?? $client->redirect_uris[0], PHP_URL_HOST) }}</b>.
                        Erlaube den Zugriff nur, wenn du die Verbindung gerade selbst gestartet hast.</p>

                    @include('mcp._demo')

                    <div class="row">
                        <div class="col-xs-6">
                            <form method="POST" action="{{ route('passport.authorizations.deny') }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                                <button class="btn btn-block btn-default waves-effect" type="submit">Ablehnen</button>
                            </form>
                        </div>
                        <div class="col-xs-6">
                            <form method="POST" action="{{ route('passport.authorizations.approve') }}">
                                @csrf
                                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                                <button class="btn btn-block btn-nicered waves-effect" type="submit">Erlauben</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </body>
@endsection
