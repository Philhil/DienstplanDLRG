#!/bin/bash
# Prints everything that is newer than in the given image, nothing if a new build would not change it.
#   docker/check-updates.sh ghcr.io/philhil/dienstplandlrg:latest
set -euo pipefail

image=$1
base=$(sed -n 's/^FROM \(php:[^ ]*\) AS base$/\1/p' "$(dirname "$0")/../Dockerfile")

php_version() {
    docker run --rm --entrypoint php "$1" -r 'echo PHP_VERSION;'
}

composer_version() {
    docker run --rm --entrypoint composer "$1" --version --no-ansi | awk '/^Composer version/ {print $3}'
}

# Debian packages, nginx is one of them
docker run --rm --user root --entrypoint sh "$image" -c 'apt-get update -qq >&2 && apt-get -s upgrade' | sed -n 's/^Inst //p'

old=$(php_version "$image")
new=$(php_version "$base")
[ "$old" = "$new" ] || echo "PHP $old -> $new"

old=$(composer_version "$image")
new=$(composer_version composer:2)
[ "$old" = "$new" ] || echo "Composer $old -> $new"
