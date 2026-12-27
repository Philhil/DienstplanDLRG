@extends('_layouts.application')

@section('head')
    <!-- Bootstrap Select Css -->
    <link href="/plugins/bootstrap-select/css/bootstrap-select.css" rel="stylesheet" />
@endsection

@section('content')
    @if($errors->any())
        <div class="col-xs-12"><div class="alert alert-danger">{{$errors->first()}}</div></div>
    @endif

    @include('whatsappgroup._guide')

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    Abgleich: {{$group->name}}
                    <small>Letzter Abgleich: @include('whatsappgroup._last_check')</small>
                </h2>
            </div>
            <div class="body">
                <p><b>Wer darf rein:</b> @include('whatsappgroup._rule')</p>
                <form action="{{ route('whatsappgroup.check', $group->id) }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="form-group">
                        <label for="participants">Aktuelle Teilnehmer aus WhatsApp (CSV-Datei mit den Spalten nummer;name)</label>
                        <input type="file" id="participants" name="participants" accept=".csv,text/csv">
                        <p class="text-muted m-t-10">Die Datei bitte nicht vorher in Excel speichern. Sie wird nur ausgewertet und nicht gespeichert.</p>
                    </div>
                    <button type="submit" class="btn btn-success waves-effect"><i class="material-icons">compare_arrows</i> Abgleich starten</button>
                    <a href="{{ route('whatsappgroup.edit', $group->id) }}" class="btn btn-warning waves-effect">Regeln bearbeiten</a>
                    <a href="{{ route('whatsappgroup.index') }}" class="btn btn-default waves-effect">Zurück</a>
                </form>
            </div>
        </div>
    </div>

    @if($group->mode === \App\WhatsappGroup::MODE_ASSIGNED)
        <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
            <div class="card">
                <div class="header">
                    <h2>
                        Zugeordnete Personen
                        <small>{{$members->count()}} Person(en)</small>
                    </h2>
                </div>
                <div class="body table-responsive">
                    <form action="{{ route('whatsappgroup.members.remove', $group->id) }}" method="post">
                        @csrf
                        @method('DELETE')
                        @include('groupmember._persons', ['persons' => $members, 'prefix' => 'member', 'empty' => 'Noch niemand zugeordnet'])
                        <button type="submit" class="btn btn-danger waves-effect" @disabled($members->isEmpty())>Auswahl entfernen</button>
                    </form>
                </div>
            </div>
        </div>

        @include('groupmember._add', ['showUrl' => route('whatsappgroup.show', $group->id), 'addUrl' => route('whatsappgroup.members.add', $group->id)])
    @endif
@endsection

@section('post_body')
    @include('groupmember._script')
    <script>
        $('#copy-script').on('click', function () {
            //navigator.clipboard gibt es nur über HTTPS, daher über ein kurz eingeblendetes Textfeld
            var field = $('<textarea>').val($('#export-script').val()).css({position: 'fixed', top: 0, opacity: 0}).appendTo('body');
            field[0].select();
            var copied = document.execCommand('copy');
            field.remove();
            $('#copy-result').text(copied ? 'Kopiert' : 'Kopieren nicht möglich, bitte unten "Skript anzeigen" nutzen.');
        });
    </script>
@endsection
