#!/bin/sh
# Nightly backup of the database to /opt/backups, two weeks kept.
# Cron, once: echo '30 3 * * * root /opt/myapp-backend/docker/server/backup.sh' > /etc/cron.d/myapp-backup
# Restore into an empty database: gunzip -c <file> | docker compose exec -T postgres psql -U wand -d wand
set -e
cd "$(dirname "$0")"
mkdir -p /opt/backups
OUT=/opt/backups/db-$(date +%Y-%m-%d-%H%M).sql.gz
docker compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip > "$OUT.part"
mv "$OUT.part" "$OUT"
find /opt/backups -name 'db-*.sql.gz' -mtime +14 -delete
echo "Backed up to $OUT"
