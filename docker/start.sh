#!/bin/sh
# Starts the API on Render: Apache on $PORT, after caching config and migrating, with the queue
# worker (queued emails) and the scheduler (scheduled forms, prune) running beside it.
set -e
cd /var/www/html

PORT="${PORT:-10000}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

as_web() { runuser -u www-data -- "$@"; }

chown -R www-data:www-data storage bootstrap/cache
as_web php artisan storage:link --force >/dev/null 2>&1 || true
as_web php artisan config:cache
as_web php artisan route:cache
as_web php artisan view:cache

# The port opens first: Render gives up on a service that takes too long to open one, and
# migrations over the network to Aiven can take minutes. A failed migration is logged and the
# site stays up, so its cause can be read and fixed.
apache2-foreground &
APACHE=$!
trap 'kill -TERM "$APACHE"' TERM INT

# An empty database is built once, by hand, from database/schema.
if ! as_web php artisan migrate:status >/dev/null 2>&1; then
    echo "EMPTY DATABASE: run php artisan app:single-setup --admin-email=... to build it." >&2
elif ! as_web php artisan migrate --force; then
    echo "MIGRATIONS FAILED: the site is running on an older database. See the error above." >&2
fi

# Restarted if they stop; --max-time lets the worker pick up a fresh deploy's code regularly.
( while true; do as_web php artisan queue:work --sleep=3 --tries=3 --max-time=3600 || true; sleep 2; done ) &
( while true; do as_web php artisan schedule:work || true; sleep 2; done ) &

wait "$APACHE"
