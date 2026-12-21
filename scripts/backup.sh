#!/usr/bin/env bash
#
# Backup of BeaconPit: MySQL dump (consistent, --single-transaction) and archive of the storage volume, timestamped,
# with a SHA-256 checksum file. Old sets are removed after BACKUP_RETENTION_DAYS.
#
#   ./scripts/backup.sh                         # production stack (compose.prod.yaml), from the directory of the stack
#   BACKUP_DIR=/srv/backups ./scripts/backup.sh
#   BACKUP_MODE=container MYSQL_CONTAINER=mysql-test STORAGE_DIR=/tmp/storage ./scripts/backup.sh   # test container
#   BACKUP_MODE=host DB_HOST=127.0.0.1 DB_DATABASE=testing DB_PASSWORD=... ./scripts/backup.sh       # CI service
#
# Writes BACKUP_DIR/beaconpit-<UTC timestamp>-db.sql.gz, -storage.tar.gz and -SHA256SUMS, and prints the set prefix
# on stdout (for restore.sh). Settings: scripts/backup-common.sh. BACKUP_RETENTION_DAYS defaults to 14 (0 = keep all).
# Copy BACKUP_DIR off the server afterwards (S3, another host): a backup kept on the same disk is not a backup.
#
# Cron example (every night at 02:30, from the directory of compose.prod.yaml):
#   30 2 * * * cd /srv/beaconpit && BACKUP_DIR=/srv/backups ./scripts/backup.sh >> /var/log/beaconpit-backup.log 2>&1

set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=scripts/backup-common.sh
. "$SCRIPT_DIR/backup-common.sh"

RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
mkdir -p "$BACKUP_DIR"
PREFIX="$BACKUP_DIR/beaconpit-$STAMP"
DB="$(database_name)"
started=$(date +%s)

log "Backup $STAMP, mode $BACKUP_MODE, database $DB"

# Written to a .part file first: an interrupted dump never looks like a valid backup.
dump_database "$DB" | gzip -9 > "$PREFIX-db.sql.gz.part"
mv "$PREFIX-db.sql.gz.part" "$PREFIX-db.sql.gz"
# A complete mysqldump always ends with this line; its absence means a truncated dump.
grep -q '^-- Dump completed' <<< "$(gunzip -c "$PREFIX-db.sql.gz" | tail -1)" || die "the dump looks truncated"
files=("$(basename "$PREFIX-db.sql.gz")")
log "Database saved: $(du -h "$PREFIX-db.sql.gz" | cut -f1)"

if storage_enabled; then
    dump_storage > "$PREFIX-storage.tar.gz.part"
    mv "$PREFIX-storage.tar.gz.part" "$PREFIX-storage.tar.gz"
    files+=("$(basename "$PREFIX-storage.tar.gz")")
    log "Storage saved: $(du -h "$PREFIX-storage.tar.gz" | cut -f1)"
else
    log "Storage skipped (set STORAGE_DIR outside compose mode)"
fi

(cd "$BACKUP_DIR" && sha256 "${files[@]}" > "beaconpit-$STAMP-SHA256SUMS")
log "Checksums: $PREFIX-SHA256SUMS"

if [ "$RETENTION_DAYS" -gt 0 ]; then
    removed=$(find "$BACKUP_DIR" -maxdepth 1 -name 'beaconpit-*' -type f -mtime +"$RETENTION_DAYS" -print -delete | wc -l)
    log "Retention $RETENTION_DAYS days: $((removed)) old file(s) removed"
fi

log "Done in $(( $(date +%s) - started )) s"
echo "$PREFIX"
