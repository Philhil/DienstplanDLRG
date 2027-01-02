# Dienstplan mit Docker

Die Images enthalten nur die Laufzeitumgebung: Debian, PHP 8.5, nginx und Composer. Der Quellcode, die `.env` und `storage` bleiben auf dem Rechner und werden in den Container eingebunden. So lassen sich PHP und nginx aktualisieren, ohne die Anwendung oder den Server anzufassen, und umgekehrt.

| | Entwicklung | Produktion |
|---|---|---|
| Datei | `docker-compose.yaml` | `docker-compose.production.yaml` |
| Image | `ghcr.io/philhil/dienstplandlrg:dev` | `ghcr.io/philhil/dienstplandlrg:latest` |
| Container | `app` (Web, Queue, Scheduler), `mariadb`, `redis`, `mailpit` | `app` (Web), `worker` (Queue), `scheduler` |
| Datenbank | eigener Container | läuft direkt auf dem Server |

## Entwicklung

```bash
git clone https://github.com/Philhil/DienstplanDLRG.git
cd DienstplanDLRG
docker compose up -d
docker compose logs -f app
```

Der erste Start dauert einige Minuten: Er installiert die Abhängigkeiten, legt `.env` mit einem `APP_KEY` an, migriert und erzeugt Demodaten.

- Anwendung: http://localhost:8080 (`admin.demodienstplan@philhil.de` / `admin`), Mails: http://localhost:8025
- Änderungen am Code wirken sofort. Nach Änderungen an `composer.lock`: `docker compose exec app composer install`
- Tests: `docker compose exec app vendor/bin/phpunit`. **Sie leeren die Entwicklungsdatenbank.** Neue Demodaten: `docker compose exec app php artisan demo:createDemoClient`
- Meldet der Container, dass `storage` nicht beschreibbar ist, `APP_UID` und `APP_GID` auf die Werte von `id -u` und `id -g` setzen: `export APP_UID=$(id -u) APP_GID=$(id -g)`
- Image selbst bauen (Änderungen an `docker/`, oder ARM-Rechner, denn das fertige Image gibt es nur für amd64): `docker compose up -d --build`

## Produktion einrichten

Der Server braucht Docker mit Compose-Plugin, Git und die vorhandene Datenbank. PHP und Composer auf dem Server sind nicht mehr nötig. Alle Befehle laufen im Verzeichnis der Anwendung (Checkout von `master`).

### 1. Datenbank sichern

```bash
mysqldump --single-transaction -u BENUTZER -p DATENBANK > ~/dienstplan-vor-docker.sql
ls -lh ~/dienstplan-vor-docker.sql
```

### 2. Datenbank für die Container erreichbar machen

Die Container haben das feste Netz `172.30.71.0/24` (änderbar mit `APP_NETWORK`). Drei Dinge sind nötig, **die Firewall zuerst**:

1. Firewall: Port 3306 nur für dieses Netz öffnen, von außen muss er gesperrt sein. Beispiel ufw:

   ```bash
   ufw allow from 172.30.71.0/24 to any port 3306 proto tcp
   ufw status verbose                  # "Default: deny (incoming)"
   ```

   Diese Voreinstellung ist wichtig: Sie verhindert, dass der Container andere Dienste des Servers erreicht. Läuft Mail oder Redis auf dem Server selbst, deren Port genauso freigeben, sonst nichts. Der Datenbankbenutzer aus Punkt 3 darf nur die Datenbank des Dienstplans sehen.

2. MariaDB muss außerhalb von `127.0.0.1` lauschen: in der Konfiguration (Debian: `/etc/mysql/mariadb.conf.d/50-server.cnf`) `bind-address = 0.0.0.0` setzen und MariaDB neu starten. Die Adresse der Docker-Bridge allein einzutragen ist riskant: Startet MariaDB nach einem Neustart vor Docker, gibt es sie noch nicht und die Datenbank startet nicht. Danach von einem anderen Rechner prüfen, dass Port 3306 nicht erreichbar ist.

3. Benutzer für das Netz anlegen:

   ```sql
   CREATE USER 'dienstplan'@'172.30.71.%' IDENTIFIED BY 'PASSWORT';
   GRANT ALL PRIVILEGES ON DATENBANK.* TO 'dienstplan'@'172.30.71.%';
   ```

### 3. Eigenen Benutzer anlegen

Der Container läuft mit einem Benutzer, dem auf dem Server nur `storage` gehört. Der Code gehört weiter dir und ist für ihn nur lesbar.

```bash
sudo useradd --system --no-create-home --shell /usr/sbin/nologin dienstplan
sudo chown -R dienstplan:dienstplan storage
id dienstplan                          # Werte für APP_UID und APP_GID
```

Diesen Benutzer **nicht** in die Gruppe `docker` aufnehmen, sie kommt Root-Rechten gleich.

### 4. Einstellungen

Die vorhandene `.env` behalten (vorher kopieren) und anpassen. Ohne vorhandene `.env`: `.env.production.example` nach `.env` kopieren, `APP_KEY` erzeugt `echo "base64:$(openssl rand -base64 32)"`.

| Eintrag | Wert |
|---|---|
| `COMPOSE_FILE` | `docker-compose.production.yaml`. **Fehlt er, startet `docker compose` die Entwicklungsumgebung.** |
| `APP_UID`, `APP_GID` | der Benutzer aus Schritt 3: `id -u dienstplan`, `id -g dienstplan` |
| `CODE_UID`, `CODE_GID` | Besitzer des Verzeichnisses, nur für Composer: `stat -c '%u %g' .` |
| `APP_NETWORK` | die ersten drei Zahlen des Netzes aus Schritt 2, Standard `172.30.71` |
| `APP_MEMORY` | höchster Speicher je Container, Standard `1g` |
| `DB_HOST` | `host.docker.internal`, denn `127.0.0.1` wäre der Container selbst |
| `DB_USERNAME`, `DB_PASSWORD` | der Benutzer aus Schritt 2 |
| `MAIL_HOST`, `REDIS_HOST` | ebenfalls `host.docker.internal`, falls bisher `127.0.0.1` oder `localhost` |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY`, `APP_TIMEZONE` | **unverändert lassen.** Fehlt `APP_TIMEZONE`, galt bisher UTC, dann auch jetzt nicht eintragen. |
| `SESSION_SECURE_COOKIE` | `true` (setzt HTTPS voraus) |
| `QUEUE_DRIVER` | `database` (der Name ist hier nicht `QUEUE_CONNECTION`) |
| `BACKUP_DISK` | `s3` (Standard) oder `local` |

Werte mit Sonderzeichen wie `$` oder `#` in einfache Anführungszeichen setzen. `.env` schützen: `chmod 600 .env`. Der Container muss die Datei nicht lesen können, er bekommt die Werte beim Start.

### 5. Alte Installation anhalten

Der bisherige **Queue-Worker** (supervisor oder systemd) und der **Cronjob** mit `schedule:run` müssen aus sein und dürfen auch nach einem Neustart nicht wiederkommen. Sonst gehen Mails und Sicherungen doppelt raus. Die alten Konfigurationen für den Rückweg aufheben.

### 6. Starten

```bash
docker compose pull
docker compose run --rm composer install --no-dev
docker compose run --rm app php artisan migrate --force
docker compose up -d
docker compose ps                      # app muss "healthy" werden
curl -i http://127.0.0.1:8080/up       # 200 OK: Webserver und Datenbank arbeiten
```

Migrationen laufen in der Produktion nie von selbst, nur mit dem Befehl oben.

### 7. Reverse Proxy umstellen

Die alte nginx-Konfiguration aufheben und die Anfragen an den Container geben:

```nginx
server {
    listen 443 ssl;
    server_name dienstplan.example.com;
    # ssl_certificate ...; ssl_certificate_key ...;
    client_max_body_size 20m;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Die Anwendung glaubt diesen Angaben nur, wenn sie über den Server selbst kommen (Adresse `.1` im Netz der Container, änderbar mit `TRUSTED_PROXIES`). Davon hängt die Anmeldesperre ab, die je IP-Adresse zählt. Danach prüfen: Anmeldung, Uhrzeiten der Dienste, PDF, „Passwort vergessen“ als Mailtest.

**Zurück zum Betrieb ohne Docker:** `docker compose down`, `storage` wieder dem alten Besitzer geben, alte `.env`, alte nginx-Konfiguration, Queue-Worker und Cronjob wieder aktivieren.

## Mehrere Instanzen auf einem Server

Zum Beispiel Produktion und Demo. Jede Instanz bekommt ein eigenes Verzeichnis mit eigenem Checkout, eigener `.env` und eigenem `storage` und wird dort nach der Anleitung oben eingerichtet. Diese Werte müssen sich unterscheiden:

| | Produktion | Demo (Beispiel) |
|---|---|---|
| `COMPOSE_PROJECT_NAME` | nicht nötig (`dienstplan`) | `dienstplan-demo` |
| `APP_PORT` | `8080` | `8081` |
| `APP_NETWORK` | `172.30.71` | `172.30.72` |
| `APP_UID`, `APP_GID` | eigener Benutzer | eigener Benutzer |
| `APP_KEY` | eigener Wert | eigener Wert |
| Datenbank und Datenbankbenutzer | nur für `172.30.71.%` | nur für `172.30.72.%` |
| `IS_DEMO` | `false` | `true` |

Die Firewall braucht für jedes Netz eine eigene Freigabe, der Reverse Proxy je Adresse einen eigenen `server`-Block mit dem passenden Port. **Ohne eigenen `COMPOSE_PROJECT_NAME` ersetzt die zweite Instanz die Container der ersten.** `docker compose ls` zeigt alle Instanzen mit ihrem Verzeichnis.

Das Netz einer laufenden Instanz ändern: `docker compose down`, `APP_NETWORK`, Datenbankbenutzer und Firewall anpassen, `docker compose up -d`.

## Anwendung aktualisieren

```bash
mysqldump --single-transaction -u BENUTZER -p DATENBANK > ~/dienstplan-vor-update.sql
git rev-parse HEAD                     # für den Rückweg notieren
docker compose exec app php artisan down
git pull
docker compose run --rm composer install --no-dev
docker compose run --rm app php artisan migrate --force
docker compose up -d --force-recreate
docker compose exec app php artisan up
```

`--force-recreate` ist nötig, weil PHP den Code nur beim Start liest und Konfiguration, Routen und Ansichten dabei zwischengespeichert werden. Das gilt auch nach Änderungen an `.env`.

Meldet ein Befehl „Das Docker-Image ist zu alt“, braucht der neue Stand ein neueres Image: `docker compose pull` ausführen und ab dem gemeldeten Befehl weitermachen.

**Zurück:** `git checkout <notierter Stand>`, dann ab `composer install` wie oben, aber ohne `migrate`. Kommt der alte Stand mit der geänderten Datenbank nicht zurecht, zusätzlich die Sicherung einspielen. Alles seit der Sicherung geht dabei verloren.

## Benachrichtigungen auf dem Handy (Push)

Ohne Schlüssel ist die Funktion aus und nirgends sichtbar, ebenso in einer Demo (`IS_DEMO=true`). Sie braucht HTTPS, den Queue-Worker und ausgehende HTTPS-Verbindungen zu Google, Apple, Mozilla und Microsoft. Das Schlüsselpaar **einmal** erzeugen:

```bash
docker compose run --rm app php artisan webpush:vapid --show
```

Die beiden Zeilen `VAPID_PUBLIC_KEY` und `VAPID_PRIVATE_KEY` in die `.env` eintragen, dann `docker compose up -d --force-recreate`. Ohne Docker: `php artisan webpush:vapid --show`, danach `php artisan config:clear` und den Queue-Worker neu starten.

Das Paar **nie mehr ändern** und mit der `.env` sichern: Mit neuen Schlüsseln bekommt kein Gerät mehr Benachrichtigungen, bis sein Besitzer sie im Profil aus- und wieder einschaltet. Der private Schlüssel ist geheim. Mehrere Instanzen bekommen eigene Paare. `APP_URL` muss stimmen, sie geht als Absender an die Dienste.

Lehnt ein Dienst etwas ab, steht im Protokoll `Push notification refused by …`. Abgemeldete Geräte werden von selbst gelöscht.

## PHP, nginx und Debian aktualisieren

Bei Sicherheitslücken und sonst etwa monatlich. Der Server holt neue Images nicht von selbst:

```bash
docker compose pull && docker compose up -d
```

**Zurück:** Jedes Image hat zusätzlich einen Zeitstempel als Tag (UTC), die Liste steht auf GitHub unter „Packages“. In `.env` zum Beispiel `IMAGE_TAG=20261227-0417` eintragen, dann `docker compose up -d`. Später wieder `latest` setzen, sonst kommen keine Updates mehr an.

## Welches Image der Code braucht

Die Images werden unabhängig vom Code neu gebaut. Damit ein Release nicht mit einem zu alten Image läuft, steht in `docker/runtime-version` eine Nummer. Sie kommt beim Bauen ins Image und ist gleichzeitig die Mindestversion für den Code, gehört also zu jedem Git-Tag. Bei jedem Start und jedem `php artisan` im Container werden beide verglichen. Ist das Image älter, bricht der Befehl mit einer Meldung ab. Neuere Images passen immer, Installationen ohne Docker werden nicht geprüft.

- **Wann erhöhen:** nur wenn der Code etwas Neues vom Image braucht, zum Beispiel eine PHP-Erweiterung oder eine neue PHP-Version. Im selben Pull Request wie der Code, nicht bei jedem Release und nicht für Paket-Updates.
- **Auf welchen Wert:** die Nummer des nächsten Release, zum Beispiel `2027.2`. Ändert sich vor diesem Release noch einmal etwas, `2027.2.1`.
- **Nichts entfernen**, was ältere Releases noch brauchen, denn sie laufen auch mit dem neuesten Image.
- Das neueste Image einer Nummer hat auf GitHub den Tag `runtime-2026.2`, für die Entwicklung `dev-runtime-2026.2`.

## Wann die Images gebaut werden

`.github/workflows/docker.yml` baut:

- wenn sich auf `master` eine der Docker-Dateien ändert
- wenn es etwas Neues gibt. Jeden Abend um 21:07 Uhr vergleicht `docker/check-updates.sh` das veröffentlichte Image mit den aktuellen Versionen von Debian-Paketen (auch nginx), PHP und Composer. Ist alles aktuell, wird nichts gebaut und nichts veröffentlicht. Der Grund für einen Bau steht in der Zusammenfassung des Laufs.
- von Hand (GitHub → Actions → „Docker images“ → „Run workflow“)

Ein Bau bei jedem Merge brächte nichts, weil der Code nicht im Image steckt.

Veröffentlicht wird erst, wenn die Tests der Anwendung im dev-Image bestanden sind und die Produktionsumgebung gestartet ist. Pull Requests bauen und testen nur.

- **Einmalig:** Nach dem ersten Lauf muss der Eigentümer das Paket auf GitHub öffentlich schalten (Packages → `dienstplandlrg` → Package settings → Change visibility → Public). Vorher schlägt `docker compose pull` ohne Anmeldung fehl.
- **60-Tage-Regel:** GitHub schaltet Zeitpläne in öffentlichen Repositories nach 60 Tagen ohne Aktivität ab. Dann unter Actions den Workflow wieder aktivieren.

## Was der Container darf

Wird die Anwendung angegriffen, soll der Rest des Servers geschützt bleiben:

- kein Root, keine Sonderrechte, eigener Benutzer
- alles ist schreibgeschützt, auch der Code. Ausnahmen: `storage` und Zwischenspeicher, die mit dem Container verschwinden
- von den PHP-Dateien führt der Webserver nur `public/index.php` aus
- begrenzter Speicher, begrenzte Zahl an Prozessen und Nachrang bei der Rechenzeit
- vom Server ist nur erreichbar, was die Firewall freigibt

Nicht geschützt sind die Daten und Zugänge des Dienstplans selbst (Datenbank, Mail, Backup-Speicher), denn die Anwendung braucht sie. Nach einem Vorfall müssen sie geändert werden.

## Fehlersuche

```bash
docker compose ps -a
docker compose logs -f app worker scheduler
docker compose exec app php artisan queue:failed    # nicht verschickte Mails
```

- `Connection refused` oder `timed out` zur Datenbank: `bind-address` oder Firewall. `Access denied`: Benutzer für `172.30.71.%`.
- Alle Benutzer haben dieselbe IP oder Links beginnen mit `http://`: Kopfzeilen im Reverse Proxy oder `TRUSTED_PROXIES` prüfen.
