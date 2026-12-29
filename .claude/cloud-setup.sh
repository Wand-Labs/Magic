#!/bin/bash
# Makes the backend tests runnable in a Claude Code cloud session (Ubuntu, PHP 8.3, PostgreSQL 16).
# Runs at each session start (.claude/settings.json), as PostgreSQL is not left running between
# sessions. Safe to run again. Everything it sets up lives and ends with that cloud computer.
set -euo pipefail
[ "${CLAUDE_CODE_REMOTE:-}" = true ] || exit 0
cd "$(dirname "$0")/.."

root() { if [ "$(id -u)" = 0 ]; then "$@"; else sudo "$@"; fi; }
sql() { root runuser -u postgres -- psql -v ON_ERROR_STOP=1 -qtAc "$1"; }

# The PHP extensions the app needs, where the cloud image lacks one.
missing=()
for pair in pdo_pgsql:pgsql gd:gd zip:zip bcmath:bcmath mbstring:mbstring dom:xml curl:curl; do
    php -m | grep -ix "${pair%%:*}" >/dev/null || missing+=("php8.3-${pair##*:}")
done
if [ ${#missing[@]} -gt 0 ]; then
    root apt-get update -qq
    root env DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "${missing[@]}"
fi

root service postgresql start
for _ in {1..30}; do pg_isready -q -h 127.0.0.1 && break; sleep 1; done
[ "$(sql "SELECT 1 FROM pg_roles WHERE rolname = 'wand'")" ] || sql "CREATE ROLE wand LOGIN SUPERUSER PASSWORD 'wand'"
for db in wand testing; do
    [ "$(sql "SELECT 1 FROM pg_database WHERE datname = '$db'")" ] || sql "CREATE DATABASE $db OWNER wand"
done

composer install --no-interaction --prefer-dist --no-progress --quiet
if [ ! -f .env ]; then
    sed 's/^DB_PASSWORD=$/DB_PASSWORD=wand/' .env.example > .env
    php artisan key:generate --quiet
fi

echo "Ready: run tests with 'php artisan test --compact <file>'. They use the database 'testing'."
