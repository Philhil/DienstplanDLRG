@extends('_layouts.base')

@section('head')
    <!-- Login Page Css -->
    <link href="/css/login.css" rel="stylesheet">
    @include('auth._animation')
@endsection

@section('body')
    <body class="login-background login-animation">
        <div class="login-page">
            <div class="login-box">
                <div class="logo card-header">
                    <a href="javascript:void(0);"><b>Dienstplan</b></a>
                    <small>Online</small>
                </div>
                <div class="card">
                    <div class="body register">
                        <div class="register-done"><i class="material-icons">check</i></div>
                        <h1>Fast geschafft!</h1>
                        @if (session('client'))
                            <p class="register-hint">Deine Registrierung ist eingegangen bei</p>
                            <div class="register-client">
                                <i class="material-icons">group</i>
                                <div><strong>{{ session('client') }}</strong></div>
                            </div>
                        @endif
                        <p class="register-hint">Dein Benutzer muss erst freigeschaltet werden. Sobald das passiert ist, bekommst du eine E-Mail und kannst dich anmelden.</p>
                        <a href="{{ route('login') }}" class="btn btn-block btn-default btn-login waves-effect">Zur Anmeldung</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="pull-right top-buffer footer-register">
            <a href="/impressum">Impressum</a> <a>|</a>
            <a href="/datenschutz">Datenschutz</a>
        </div>
    </body>
@endsection