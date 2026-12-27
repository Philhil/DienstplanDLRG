{{-- Anleitung für den Abgleich inkl. Skript für die Browser-Konsole ($group) --}}
<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
    <div class="card">
        <div class="header">
            <h2>
                So geht der Abgleich
                <small>Am Computer mit Chrome oder Edge. Du musst selbst Mitglied der WhatsApp-Gruppe sein.</small>
            </h2>
        </div>
        <div class="body">
            <ol id="whatsapp-guide">
                <li>Skript kopieren: <button type="button" id="copy-script" class="btn btn-primary btn-xs waves-effect">Skript kopieren</button> <span id="copy-result" role="status"></span></li>
                <li><a href="https://web.whatsapp.com" target="_blank" rel="noopener noreferrer">WhatsApp Web</a> öffnen und warten, bis alles geladen ist.</li>
                <li>Die Gruppe "{{$group->name}}" öffnen und oben auf den Gruppennamen klicken, damit die Gruppeninfo erscheint.</li>
                <li>Mit <kbd>F12</kbd> die Entwicklertools öffnen und den Reiter "Konsole" wählen.</li>
                <li>Skript einfügen und Enter drücken. Blockiert der Browser das Einfügen, zuerst <code>allow pasting</code> eintippen und Enter drücken.</li>
                <li>Den Namen der Gruppe eingeben. Die CSV-Datei wird heruntergeladen.</li>
                <li>Die Anzahl in der Konsole mit der Gruppeninfo vergleichen. Weicht sie ab, WhatsApp Web neu laden und ab Schritt 3 wiederholen.</li>
                <li>Die CSV-Datei unten auswählen und den Abgleich starten. Nicht vorher in Excel speichern.</li>
                <li>Das Ergebnis in WhatsApp umsetzen: Personen entfernen und hinzufügen. Danach die CSV-Datei löschen, sie enthält Handynummern.</li>
            </ol>
            <details>
                <summary class="btn btn-default btn-xs waves-effect">Skript anzeigen</summary>
                <p class="text-muted m-t-10">Das Skript liest nur die lokalen Daten im Browser. Es sendet nichts und ändert nichts in WhatsApp. Es ist keine offizielle WhatsApp-Funktion und kann nach einem Update von WhatsApp ausfallen.</p>
                <textarea id="export-script" class="form-control" rows="12" readonly spellcheck="false" aria-label="Skript" style="font-family: monospace; font-size: 12px">{{ file_get_contents(resource_path('assets/js/whatsapp-gruppe-exportieren.js')) }}</textarea>
            </details>
        </div>
    </div>
</div>
