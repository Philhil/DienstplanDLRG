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
                    <div class="msg">Verbindung nicht möglich</div>
                    <p>Einen KI-Assistenten können nur Admins der ausgewählten Gliederung verbinden, und nur wenn er für diese Gliederung eingeschaltet ist. Du bist angemeldet als {{ Auth::user()->email }}.</p>
                    <p>Soll es eine andere Gliederung sein, wähle sie zuerst im Dienstplan aus und starte die Verbindung dann neu.</p>
                    <a href="/"><button type="button" class="btn btn-block btn-nicered waves-effect">Zum Dienstplan</button></a>
                </div>
            </div>
        </div>
    </div>
    </body>
@endsection
