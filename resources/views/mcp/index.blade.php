@extends('_layouts.application')

@section('content')
    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>
                    KI-Assistent verbinden
                    <small>Große Dienste aus einer Liste anlegen, vom letzten Jahr übernehmen oder viele Positionen auf einmal ändern.</small>
                </h2>
            </div>
            <div class="body">
                <p>Adresse des Dienstplans für den Assistenten:</p>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <input type="text" id="mcp-url" class="form-control" readonly style="flex: 1;" value="{{ route('mcp.server') }}">
                    <button class="btn btn-default waves-effect" type="button" onclick="copyMcpUrl()" title="Kopieren" style="white-space: nowrap; flex-shrink: 0;">
                        <i class="material-icons">content_copy</i> Kopieren
                    </button>
                </div>
                <span id="mcp-copy-feedback" style="display:none; color: green; font-size: 0.85em;">URL kopiert!</span>

                <h5 class="m-t-20">So geht es in Claude</h5>
                <ol>
                    <li>In Claude die Einstellungen öffnen und dort die Konnektoren (Connectors).</li>
                    <li>„Benutzerdefinierten Konnektor hinzufügen“ wählen, als Namen „Dienstplan“ und die Adresse von oben eintragen.</li>
                    <li>Auf „Verbinden“ klicken, hier im Dienstplan anmelden und den Zugriff erlauben.</li>
                    <li>Im Chat die Liste (Excel, CSV oder Text) hochladen und zum Beispiel schreiben:
                        <em>„Lege aus dieser Liste einen Dienst am 12.07. von 9 bis 18 Uhr an.“</em> oder
                        <em>„Übernimm den Dienst vom 13.07. letzten Jahres für den 12.07.“</em></li>
                    <li>Die Vorschau prüfen. Erst nach deiner Zustimmung soll der Assistent speichern. Danach den Dienst über den Link öffnen und prüfen.</li>
                </ol>

                <h5>Gut zu wissen</h5>
                <ul>
                    <li>Der Assistent arbeitet in der Gliederung, die gerade im Dienstplan ausgewählt ist: <b>{{ Auth::user()->currentclient()->name }}</b>.</li>
                    <li>Er kann Dienste, Qualifikationen und Tags lesen, Dienste anlegen, Positionen ergänzen und bei Positionen Qualifikation, Pflicht und Bemerkung ändern. Er kann nichts löschen und niemanden einteilen.</li>
                    <li>Der Dienstplan gibt keine Personen heraus. Auch Bemerkungen und Orte bleiben hier, weil Namen darin stehen können: Der Assistent erkennt Dienste nur an Datum und Tags.
                        Alles, was du selbst schreibst oder hochlädst, erhält aber der Anbieter des Assistenten. Entferne persönliche Daten deshalb vorher aus der Liste.</li>
                    <li>Jede Änderung steht im <a href="{{ route('activitylog.index') }}">Änderungsprotokoll</a>.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
        <div class="card">
            <div class="header">
                <h2>Meine Verbindungen</h2>
            </div>
            <div class="body table-responsive">
                @if($connections->isEmpty())
                    <p>Zurzeit ist kein Assistent verbunden.</p>
                @else
                    <table class="table table-striped">
                        <thead>
                        <tr>
                            <th>Anwendung</th>
                            <th>Zuletzt erneuert</th>
                            <th>Aktion</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($connections as $connection)
                            <tr>
                                <td>{{ $connection->client->name }}</td>
                                <td>{{ $connection->created_at->format('d.m.Y H:i') }} Uhr</td>
                                <td>
                                    <form method="POST" action="{{ route('assistant.destroy', $connection->client_id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger waves-effect">Trennen</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
@endsection

@section('post_body')
    <script>
        function copyMcpUrl() {
            navigator.clipboard.writeText(document.getElementById('mcp-url').value).then(function() {
                var feedback = document.getElementById('mcp-copy-feedback');
                feedback.style.display = 'inline';
                setTimeout(function() { feedback.style.display = 'none'; }, 2500);
            });
        }
    </script>
@endsection
