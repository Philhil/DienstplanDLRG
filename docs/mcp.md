# KI-Assistent (MCP-Server)

Admins können einen KI-Assistenten wie Claude oder ChatGPT mit dem Dienstplan verbinden, über die offene Schnittstelle
MCP (Model Context Protocol). Der Assistent liest eine Liste
(Excel, CSV, Text) und legt daraus Dienste mit vielen Positionen und Fortbildungen an, übernimmt frühere für ein neues
Datum oder ändert viele Positionen auf einmal. Die Funktion ist ausgeschaltet, bis der Betreiber sie einschaltet: einmal für die ganze
Installation (`.env`) und zusätzlich für jede Gliederung einzeln (Modul *KI-Assistent (MCP)*).

## Für Admins

1. Oben rechts das eigene **Profil** öffnen. Unter *KI-Assistent verbinden* stehen die Adresse und die Anleitung.
2. Die Adresse im Assistenten als eigene Verbindung (Konnektor, App, MCP-Server) eintragen, sich im Dienstplan anmelden und den Zugriff erlauben.
3. Dem Assistenten sagen, was er tun soll, die Vorschau prüfen und zustimmen.
4. Den Dienst über den Link öffnen und prüfen.

Auch im Profil lässt sich jede eigene Verbindung sofort trennen.

| Werkzeug | Zweck |
|---|---|
| `list_options` | Qualifikationen und Tags mit ID |
| `list_services` | Dienste in einem Zeitraum, auch nach Tags, seitenweise |
| `get_service` | ein Dienst mit seinen Positionen, nur „frei“ oder „eingeteilt“ |
| `create_service` | Dienst mit Positionen anlegen |
| `copy_service` | Dienst mit neuem Datum übernehmen, ohne Personen |
| `add_positions` | Positionen zu einem Dienst ab heute ergänzen |
| `change_positions` | Qualifikation, Pflicht oder Bemerkung vieler Positionen eines Dienstes ab heute ändern |
| `list_trainings` | Fortbildungen in einem Zeitraum, auch nach Tags, seitenweise |
| `get_training` | eine Fortbildung mit Beschreibung, Positionen und Punkten, ohne Teilnehmer |
| `create_training` | Fortbildung mit Beschreibung, Positionen und Punkten anlegen |
| `copy_training` | Fortbildung mit neuem Datum übernehmen, ohne Teilnehmer |
| `create_news` | News veröffentlichen, **geht sofort als Mail an die Mitglieder** |
| `create_calendar_entry` | Termin im Kalender anlegen |

Grenzen:

- Es gelten die Rechte des Admins in der gerade ausgewählten Gliederung. Sie werden bei jedem Aufruf geprüft.
- Die acht schreibenden Werkzeuge liefern nur eine Vorschau, solange der Assistent nicht ausdrücklich `dry_run = false`
  sendet. Ob er vorher fragt, entscheidet aber der Assistent: Werkzeuge dort nicht auf „immer erlauben“ stellen.
- Pro Liste sind höchstens 200 Positionen möglich, pro Dienst 500. Dienste dürfen höchstens 3 Jahre in der Zukunft
  liegen und 31 Tage dauern. Bei einem Fehler wird nichts gespeichert.
- Fortbildungen gehen nur, wenn das Modul *Fortbildungen* für die Gliederung an ist. Sie lassen sich anlegen und kopieren, aber nicht ändern,
  höchstens 50 Positionen pro Fortbildung. Für jede Position können sich beliebig viele Mitglieder melden.
  Der Versand einer E-Mail an die Mitglieder wird weder gesetzt noch kopiert, das geht nur im Dienstplan.
- News gehen wie im Dienstplan sofort als Mail an alle oder an die Mitglieder mit den gewählten Qualifikationen. Die Vorschau nennt
  die Empfänger und ihre Zahl. Dieselbe Nachricht wird innerhalb von 24 Stunden nicht noch einmal verschickt.
- Bei Terminen bleibt das Feld *Verantwortlicher* leer, weil der Assistent keine Personen kennt. Es lässt sich im Dienstplan ergänzen.
  Bestehende News und Termine kann der Assistent weder lesen noch ändern.
- Löschen und Einteilen ist nicht möglich. Außer bei News gehen keine Mails an Helfer. Die Qualifikation lässt sich nur bei freien
  Positionen ohne Bewerbung ändern.
- Es gibt kein Rückgängig. Überschriebene Bemerkungen sind weg, die Vorschau nennt ihre Zahl.
- Jede Änderung steht im Änderungsprotokoll.
- Wer sein Passwort zurücksetzt oder gelöscht wird, verliert alle seine Verbindungen.

## Welche Daten den Dienstplan verlassen

| Der Anbieter des Assistenten erhält | Er erhält nicht |
|---|---|
| Name der Gliederung | Namen, Mailadressen, Telefonnummern, Status und IDs von Personen |
| Namen der Qualifikationen und Tags, auch der internen | wer eingeteilt ist oder sich beworben hat |
| Dienste: ID, Link, Beginn, Ende, Ort, Bemerkung, Freigabe nötig | |
| Positionen: ID, Qualifikation, Pflicht, Bemerkung, frei oder eingeteilt | |
| Fortbildungen: ID, Link, Beginn, Ende, Titel, Ort, Beschreibung, Positionen mit Punkten und Kommentar | wer an einer Fortbildung teilnimmt |
| Anzahl der Empfänger einer News, Anzahl der Termine an einem Tag | Empfänger einer News, bestehende News und Termine |

- Titel, Orte, Beschreibungen und Bemerkungen sind freie Texte und werden unverändert ausgegeben. Dort keine Namen oder Telefonnummern eintragen.
- Alles, was der Admin dem Assistenten schreibt oder hochlädt, erhält der Anbieter direkt. Listen vorher von Namen befreien.
  Deshalb auch keine Personennamen in Qualifikationen und Tags verwenden.
- Beim Verbinden erhält die Anwendung ein Zugriffstoken. Darin steht die interne Nummer des Admins, der sie verbindet,
  sonst nichts über ihn.

## Für Betreiber

1. **HTTPS** ist Pflicht, und der Server muss aus dem Internet erreichbar sein.
2. **Pakete und Tabellen:** `composer install --no-dev` und `php artisan migrate`, wie bei jedem Update.
   Die PHP-Erweiterung `sodium` wird auch ohne eingeschaltetes MCP gebraucht (`php -m | grep sodium`), im Docker-Image ist sie enthalten.
3. **Schlüssel erzeugen:** `php artisan passport:keys`. Das legt `storage/oauth-private.key` und
   `storage/oauth-public.key` an. Beide müssen dem Benutzer des Webservers gehören und die Rechte 600 haben:
   ```bash
   chown www-data:www-data storage/oauth-*.key
   chmod 600 storage/oauth-*.key
   ```
   Die Schlüssel gehören nicht ins Git und müssen Updates überstehen. Mit Docker (siehe [docker.md](docker.md)) liegt
   `storage` auf dem Server, dort den Befehl im Container ausführen. Alternativ stehen die Schlüssel in
   `PASSPORT_PRIVATE_KEY` und `PASSPORT_PUBLIC_KEY` in der `.env`. Mit neuen Schlüsseln werden die ausgegebenen
   Zugriffstoken ungültig.
4. **Einschalten** in der `.env`:
   ```bash
   APP_URL=https://dienstplan.example.de
   MCP_ENABLED=true
   ```
   Danach `php artisan config:clear`, mit Docker stattdessen `docker compose up -d --force-recreate`. Dann als Superadmin die Gliederung öffnen und bei den Modulen *KI-Assistent (MCP)*
   einschalten, für jede Gliederung einzeln. Ausschalten sperrt ihre Verbindungen sofort. Wer `route:cache` benutzt, muss es nach jeder Änderung von `MCP_ENABLED` neu ausführen.
5. **Webserver:** `/.well-known/oauth-…` muss bei Laravel ankommen (Regeln wie `location ~ /\.` sperren es oft), und der
   Header `Authorization` muss an PHP weitergereicht werden.
6. **Prüfen:** `https://…/.well-known/oauth-authorization-server` muss JSON liefern, in dem alle Adressen mit `https://`
   beginnen. Hinter einem Reverse Proxy muss dafür `TRUSTED_PROXIES` in der `.env` gesetzt sein, sonst steht dort `http://`
   und die Verbindung schlägt fehl. Ohne diese Einstellung zählt außerdem die Begrenzung der Anfragen alle Besucher zusammen.
7. **Cronjob** (`schedule:run`, siehe README) löscht täglich abgelaufene Token und Anwendungen, die sich vor mehr als
   7 Tagen angemeldet haben und keine Verbindung mehr haben. Schlägt das Verbinden danach fehl, den Konnektor im Assistenten
   entfernen und neu hinzufügen.
8. **Datenschutzerklärung** prüfen: Der Anbieter des Assistenten erhält die oben genannten Daten.

### In der Demo

Mit `MCP_ENABLED=true` in der `.env` der Demo ist das Modul für die Demogliederung an, sobald die Demodaten neu erzeugt sind:
`php artisan demo:createDemoClient`. Das passiert auch jede Nacht um 3 Uhr. Dabei werden alle Benutzer neu angelegt, deshalb
enden alle Verbindungen und müssen am nächsten Tag neu erlaubt werden. Die Schritte für Betreiber oben gelten auch für die Demo,
mit eigenen Schlüsseln (`passport:keys`).

Mit Docker liest der Container die `.env` nur beim Start: erst `docker compose up -d --force-recreate`, dann
`docker compose exec app php artisan demo:createDemoClient`.

Das Passwort des Demo-Admins ist öffentlich: Jeder kann dort einen Assistenten verbinden und Texte in Diensten hinterlassen,
die der eigene Assistent dann liest. Alle benutzen dasselbe Konto, sehen also auch die Verbindungen der anderen, können sie trennen und teilen sich die Begrenzung von 60 Aufrufen pro Minute.
Nur zum Testen benutzen, keine echten Daten eingeben und jede Änderung vor dem Zustimmen ansehen.

### Einstellungen

`config/mcp.php`: Zugriffstoken gelten 60 Minuten. Eine Verbindung endet, wenn sie 30 Tage nicht benutzt wird.
`MCP_REDIRECT_DOMAINS` legt fest, zu welchen Adressen (Anfang der URL) die Anmeldung zurückführen darf, Standard:
`https://claude.ai/api/mcp,https://claude.com/api/mcp,https://chatgpt.com/connector/oauth,http://localhost`.
Das sind Claude, ChatGPT und Programme auf dem eigenen Rechner. Für andere Assistenten deren Adresse ergänzen.

### Ausschalten

`MCP_ENABLED=false`, dann `config:clear` und gegebenenfalls `route:cache`. Alle Adressen für MCP und OAuth sind dann weg.
