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
                        <li class="active" aria-current="step"><b>1</b> Gliederung</li>
                        <li><b>2</b> Deine Daten</li>
                    </ol>
                    <h1>Zu welcher Gliederung gehörst du?</h1>
                    <p class="register-hint">Dort wird deine Anmeldung geprüft und freigeschaltet.</p>

                    @if ($errors->has('client'))
                        <p class="register-hint col-red" role="alert"><strong>{{ $errors->first('client') }}</strong></p>
                    @endif

                    <form id="choose_client" method="GET" action="{{ route('register') }}">
                        <div class="register-search">
                            <i class="material-icons">search</i>
                            <input type="search" id="search" autocomplete="off" placeholder="Gliederung suchen" aria-label="Gliederung suchen">
                        </div>
                        <div class="register-clients" role="radiogroup" aria-label="Gliederung">
                            @foreach($clients as $client)
                                <div>
                                    <input type="radio" name="client" id="client_{{ $client->id }}" value="{{ $client->id }}" class="with-gap radio-col-red" required>
                                    <label for="client_{{ $client->id }}">{{ $client->name }}</label>
                                </div>
                            @endforeach
                            <p id="no_client" role="status" hidden>Keine Gliederung gefunden. Prüfe die Schreibweise oder suche nach einem Teil des Namens.</p>
                        </div>
                        <details>
                            <summary><i class="material-icons">help_outline</i> Meine Gliederung ist nicht dabei</summary>
                            <p>Dann nutzt sie den Dienstplan noch nicht. Bitte wähle keine andere aus, sondern frag in deiner Gliederung nach.</p>
                        </details>
                        <button class="btn btn-block btn-nicered btn-login waves-effect" type="submit">Weiter</button>
                    </form>

                    <div class="login-divider">Schon ein Konto?</div>
                    <a href="{{ route('login') }}" class="btn btn-block btn-default btn-login waves-effect">Zur Anmeldung</a>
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
        (function () {
            var form = document.getElementById('choose_client');
            var button = form.querySelector('button[type=submit]');
            var search = document.getElementById('search');
            var rows = Array.from(form.querySelectorAll('.register-clients > div'));

            function update() {
                var isChosen = !!form.querySelector('input[name=client]:checked');
                button.disabled = !isChosen;
                button.textContent = isChosen ? 'Weiter' : 'Bitte Gliederung auswählen';
            }

            //"Muehl" and "mühl" both find "Mühlbach"
            function simplify(text) {
                return text.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
                    .replace(/[^a-z0-9]+/g, ' ').trim();
            }

            function filter() {
                var words = simplify(search.value).split(' ');
                rows.forEach(function (row) {
                    var name = simplify(row.textContent);
                    row.hidden = !words.every(function (word) { return name.includes(word); });
                    //nobody continues with a client that is out of sight
                    if (row.hidden) {
                        row.querySelector('input').checked = false;
                    }
                });
                document.getElementById('no_client').hidden = rows.some(function (row) { return !row.hidden; });
                update();
            }

            form.addEventListener('change', update);
            search.addEventListener('input', filter);
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });
            //the browser restores the choice after "back"
            window.addEventListener('pageshow', filter);
            filter();
        })();
    </script>
    </body>
@endsection
