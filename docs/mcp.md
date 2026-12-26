# KI-Assistent (MCP-Server)

Admins können einen KI-Assistenten wie Claude mit dem Dienstplan verbinden. Der Assistent liest eine Liste
(Excel, CSV, Text) und legt daraus einen Dienst mit vielen Positionen an, oder er übernimmt einen früheren Dienst
für ein neues Datum. Die Funktion ist ausgeschaltet, bis der Betreiber sie einschaltet.

## Für Admins

Im Menü unter *Administration* steht **KI-Assistent** mit der Adresse, der Anleitung und den eigenen Verbindungen.
Dort lässt sich jede Verbindung sofort trennen.

| Werkzeug | Zweck |
|---|---|
| `list_qualifications` | Qualifikationen mit ID |
| `list_services` | kommende oder vergangene Dienste, seitenweise |
| `get_service` | ein Dienst mit Positionen, nur „frei“ oder „besetzt“ |
| `create_service` | Dienst mit Positionen anlegen, mit `dry_run` nur Vorschau |
| `copy_service` | Dienst mit neuem Datum übernehmen, ohne Personen, mit `dry_run` nur Vorschau |
| `add_positions` | Positionen zu einem Dienst ab heute ergänzen |

- Es gelten die Rechte des Admins in der gerade ausgewählten Gliederung. Sie werden bei jedem Aufruf geprüft.
- Löschen und Einteilen ist nicht möglich, es gehen keine Mails an Helfer.
- Pro Aufruf sind höchstens 200 Positionen möglich, pro Dienst 500. Dienste dürfen höchstens 3 Jahre in der Zukunft
  liegen und 31 Tage dauern. Bei einem Fehler wird nichts angelegt.
- Wer sein Passwort zurücksetzt, trennt damit alle seine Verbindungen.
- Namen und Kontaktdaten der Helfer werden nicht ausgegeben. Bemerkungen, Kommentare und Orte schon: Was dort an
  persönlichen Daten eingetragen ist, geht an den Anbieter des Assistenten.

## Für Betreiber

1. **HTTPS** ist Pflicht, und der Server muss aus dem Internet erreichbar sein.
2. **Tabellen anlegen:** `php artisan migrate`
3. **Schlüssel erzeugen:** `php artisan passport:keys`. Das legt `storage/oauth-private.key` und
   `storage/oauth-public.key` an. Beide müssen dem Benutzer des Webservers gehören und die Rechte 600 haben:
   ```bash
   chown www-data:www-data storage/oauth-*.key
   chmod 600 storage/oauth-*.key
   ```
   Die Schlüssel gehören nicht ins Git und müssen Updates überstehen (bei Docker ein Volume verwenden). Alternativ
   stehen sie in `PASSPORT_PRIVATE_KEY` und `PASSPORT_PUBLIC_KEY` in der `.env`. Mit neuen Schlüsseln werden die
   ausgegebenen Zugriffstoken ungültig.
4. **Einschalten** in der `.env`:
   ```bash
   APP_URL=https://dienstplan.example.de
   MCP_ENABLED=true
   ```
   Danach `php artisan config:clear`. Wer `route:cache` benutzt, muss es nach jeder Änderung von `MCP_ENABLED` neu ausführen.
5. **Webserver:** `/.well-known/oauth-…` muss bei Laravel ankommen (Regeln wie `location ~ /\.` sperren es oft), und der
   Header `Authorization` muss an PHP weitergereicht werden.
6. **Prüfen:** `https://…/.well-known/oauth-authorization-server` muss JSON liefern, in dem alle Adressen mit `https://`
   beginnen. Hinter einem Reverse Proxy muss dafür `TRUSTED_PROXIES` in der `.env` gesetzt sein, sonst steht dort `http://`
   und die Verbindung schlägt fehl. Ohne diese Einstellung zählt außerdem die Begrenzung der Anfragen alle Besucher zusammen.
7. **Cronjob** (`schedule:run`, siehe README) löscht täglich abgelaufene Token und Anwendungen, die sich vor mehr als
   7 Tagen angemeldet haben und keine Verbindung mehr haben. Schlägt das Verbinden danach fehl, den Konnektor in Claude
   entfernen und neu hinzufügen.

Datenschutz: Der Anbieter des Assistenten erhält die Daten, die der Admin abfragt oder hochlädt. Das gehört gegebenenfalls
in die Datenschutzerklärung.

### Einstellungen

`config/mcp.php`: Zugriffstoken gelten 60 Minuten. Eine Verbindung endet, wenn sie 30 Tage nicht benutzt wird.
`MCP_REDIRECT_DOMAINS` legt fest, zu welchen Adressen (Anfang der URL) die Anmeldung zurückführen darf, Standard:
`https://claude.ai/api/mcp,https://claude.com/api/mcp,http://localhost`.

### Ausschalten

`MCP_ENABLED=false`, dann `config:clear` und gegebenenfalls `route:cache`. Alle Adressen für MCP und OAuth sind dann weg.
