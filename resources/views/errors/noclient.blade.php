@extends('_layouts.base')

@section('body')
    <body>
    <div class="container-fluid p-t-20">
        <div class="card">
            <div class="header">
                <h2>Hallo {{ Auth::user()->first_name }}, du gehörst zurzeit zu keiner Gliederung.</h2>
            </div>
            <div class="body">
                <p>Beantrage hier die Aufnahme in deine Gliederung. Sobald dich dort jemand freigibt, kannst du den Dienstplan wieder nutzen.</p>
                @include('client._apply')
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-default waves-effect">Abmelden</button>
                </form>
            </div>
        </div>
        <div class="pull-right">
            <a href="/impressum">Impressum</a> |
            <a href="/datenschutz">Datenschutz</a>
        </div>
    </div>
    </body>
@endsection
