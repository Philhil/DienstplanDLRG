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
                    <ol class="register-steps">
                        <li class="done"><b><i class="material-icons">check</i></b> Gliederung</li>
                        <li class="active" aria-current="step"><b>2</b> Deine Daten</li>
                    </ol>
                    <h1>Deine Daten</h1>

                    <div class="register-client">
                        <i class="material-icons">group</i>
                        <div><small>Du registrierst dich bei</small> <strong>{{ $client->name }}</strong></div>
                        <a href="{{ route('register') }}" aria-label="Gliederung ändern">Ändern</a>
                    </div>

                    <form id="sign_up" method="POST" action="{{ route('register') }}">
                        {{ csrf_field() }}
                        <input type="hidden" name="client" value="{{ $client->id }}">

                        <div class="input-group form-group{{ $errors->has('first_name') ? ' has-error' : '' }}">
                            <span class="input-group-addon">
                                <i class="material-icons">person</i>
                            </span>
                            <div class="form-line">
                                <input type="text" id="first_name" class="form-control" name="first_name" value="{{ old('first_name') }}" placeholder="Vorname" aria-label="Vorname" maxlength="255" autocomplete="given-name" required>
                            </div>
                            @if ($errors->has('first_name'))
                                <span class="help-block"><strong>{{ $errors->first('first_name') }}</strong></span>
                            @endif
                        </div>

                        <div class="input-group form-group{{ $errors->has('name') ? ' has-error' : '' }}">
                            <span class="input-group-addon">
                                <i class="material-icons">person</i>
                            </span>
                            <div class="form-line">
                                <input type="text" id="name" class="form-control" name="name" value="{{ old('name') }}" placeholder="Nachname" aria-label="Nachname" maxlength="255" autocomplete="family-name" required>
                            </div>
                            @if ($errors->has('name'))
                                <span class="help-block"><strong>{{ $errors->first('name') }}</strong></span>
                            @endif
                        </div>

                        <div class="input-group form-group{{ $errors->has('email') ? ' has-error' : '' }}">
                            <span class="input-group-addon">
                                <i class="material-icons">email</i>
                            </span>
                            <div class="form-line">
                                <input type="email" id="email" class="form-control" name="email" value="{{ old('email') }}" placeholder="E-Mail" aria-label="E-Mail" maxlength="255" autocomplete="email" required>
                            </div>
                            @if ($errors->has('email'))
                                <span class="help-block"><strong>{{ $errors->first('email') }}</strong></span>
                            @endif
                        </div>

                        <div class="input-group form-group{{ $errors->has('password') ? ' has-error' : '' }}">
                            <span class="input-group-addon">
                                <i class="material-icons">lock</i>
                            </span>
                            <div class="form-line">
                                <input type="password" id="password" class="form-control" name="password" placeholder="Passwort (mindestens 8 Zeichen)" aria-label="Passwort (mindestens 8 Zeichen)" minlength="8" autocomplete="new-password" required>
                                <button type="button" id="show_password" class="register-eye" aria-label="Passwort anzeigen" aria-pressed="false"><i class="material-icons">visibility</i></button>
                            </div>
                            @if ($errors->has('password'))
                                <span class="help-block"><strong>{{ $errors->first('password') }}</strong></span>
                            @endif
                        </div>

                        <div class="register-captcha">{!! captcha_img('flat') !!}</div>
                        <div class="input-group form-group{{ $errors->has('captcha') ? ' has-error' : '' }}">
                            <span class="input-group-addon">
                                <i class="material-icons">vpn_key</i>
                            </span>
                            <div class="form-line">
                                <input type="text" id="captcha" class="form-control" name="captcha" placeholder="Code aus dem Bild" aria-label="Code aus dem Bild" autocomplete="off" autocapitalize="off" required>
                            </div>
                            @if ($errors->has('captcha'))
                                <span class="help-block"><strong>{{ $errors->first('captcha') }}</strong></span>
                            @endif
                        </div>

                        <input type="text" name="zip" style="display: none;" value="spamprevention">
                        <input type="text" name="street" style="display: none;" value="">

                        <button class="btn btn-block btn-nicered btn-login waves-effect" type="submit">Registrieren</button>
                        <a href="{{ route('register') }}" class="btn btn-block btn-default btn-login waves-effect">
                            <i class="material-icons">arrow_back</i>
                            <span>Zurück</span>
                        </a>
                    </form>
                </div>
            </div>
        </div>
        <div class="pull-right top-buffer footer-register">
            <a href="/impressum">Impressum</a> <a>|</a>
            <a href="/datenschutz">Datenschutz</a>
        </div>
    </div>

    <!-- Jquery Core Js -->
    <script src="/plugins/jquery/jquery.min.js"></script>

    <!-- Bootstrap Core Js -->
    <script src="/plugins/bootstrap/js/bootstrap.js"></script>

    <!-- Waves Effect Plugin Js -->
    <script src="/plugins/node-waves/waves.js"></script>

    <!-- Custom Js -->
    <script src="/js/admin.js"></script>

    <script>
        document.getElementById('show_password').addEventListener('click', function () {
            var password = document.getElementById('password');
            var isShown = password.type === 'password';
            password.type = isShown ? 'text' : 'password';
            this.setAttribute('aria-pressed', isShown);
            this.querySelector('i').textContent = isShown ? 'visibility_off' : 'visibility';
        });
    </script>
    </body>
@endsection
