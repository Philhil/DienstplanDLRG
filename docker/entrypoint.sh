#!/bin/bash
# bash statt sh: sh ist in Debian die Shell "dash", und die verwirft Variablen mit Punkt im Namen (impressum.name, OFFER.DIENSTPLAN)
set -e

cd /var/www/html

fail() {
    echo "[entrypoint] $1" >&2
    exit 1
}

[ -f artisan ] || fail "Die Anwendung ist nicht unter /var/www/html eingebunden"
for dir in storage bootstrap/cache; do
    [ -w "$dir" ] || fail "$dir ist für Benutzer $(id -u):$(id -g) nicht beschreibbar, APP_UID und APP_GID prüfen"
done

mkdir -p storage/app/public storage/fonts storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/framework/testing storage/logs storage/debugbar

if [ "${CONTAINER_MODE:-production}" = "dev" ]; then
    if [ ! -f vendor/autoload.php ]; then
        echo "[entrypoint] Installiere Abhängigkeiten"
        composer install --no-interaction --prefer-dist
    fi

    # APP_KEY einmalig erzeugen. Eine vorhandene .env bleibt sonst unverändert.
    [ -f .env ] || cp .env.example .env
    if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=.' .env; then
        grep -q '^APP_KEY=' .env || printf '\nAPP_KEY=\n' >> .env
        php artisan key:generate --force
    fi
else
    [ -f vendor/autoload.php ] || fail "vendor fehlt: docker compose run --rm composer install --no-dev"
    [ -n "${APP_KEY:-}" ] || fail "APP_KEY fehlt in .env"

    # Erst beim Start, weil die Einstellungen im Image nicht bekannt sind
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "[entrypoint] Warte auf Datenbank und migriere ..."
    tries=0
    until php artisan migrate --force; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then
            fail "Migration fehlgeschlagen"
        fi
        sleep 2
    done
fi

# Demodaten nur anlegen, wenn noch keine Gliederung existiert
if [ "${IS_DEMO:-false}" = "true" ] && [ "${DEMO_DATA_ON_START:-false}" = "true" ]; then
    clients=$(php artisan tinker --execute='echo \App\Client::count();' 2>/dev/null | tail -n 1)
    if [ "$clients" = "0" ]; then
        echo "[entrypoint] Lege Demodaten an"
        php artisan demo:createDemoClient
    fi
fi

exec "$@"
