#!/usr/bin/env bash
#
# Restores a backup set written by scripts/backup.sh: MySQL database, then the storage volume.
#
#   ./scripts/restore.sh backups/beaconpit-20261221T023000Z          # production stack (compose.prod.yaml)
#   ./scripts/restore.sh --yes backups/beaconpit-20261221T023000Z    # no question (automation, tests)
#   BACKUP_MODE=container MYSQL_CONTAINER=mysql-test STORAGE_DIR=/tmp/storage ./scripts/restore.sh --yes <prefix>
#
# Safety: the SHA-256 checksums are verified before anything is touched; the operator must type the database name
# (unless --yes); in compose mode a safety backup of the current state is taken first (SKIP_SAFETY_BACKUP=1 to skip)
# and the application is put in maintenance mode during the restore. Settings: scripts/backup-common.sh.
# Procedure around it (decision, redeployment, checks): docs/RUNBOOK.md.

set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=scripts/backup-common.sh
. "$SCRIPT_DIR/backup-common.sh"

ASSUME_YES=0
if [ "${1:-}" = "--yes" ]; then ASSUME_YES=1; shift; fi
PREFIX="${1:?Usage: restore.sh [--yes] <backup prefix, e.g. backups/beaconpit-20261221T023000Z>}"
PREFIX="${PREFIX%-SHA256SUMS}"; PREFIX="${PREFIX%-db.sql.gz}"
DIR="$(dirname "$PREFIX")"; NAME="$(basename "$PREFIX")"

[ -f "$PREFIX-SHA256SUMS" ] || die "$PREFIX-SHA256SUMS not found"
[ -f "$PREFIX-db.sql.gz" ] || die "$PREFIX-db.sql.gz not found"

log "Checking the checksums of $NAME"
(cd "$DIR" && sha256_check "$NAME-SHA256SUMS") >&2 || die "checksum mismatch: the backup is damaged, do not restore it"
gunzip -t "$PREFIX-db.sql.gz" || die "the dump is not a valid gzip file"

DB="$(database_name)"
log "About to REPLACE database '$DB' (mode $BACKUP_MODE)$( [ -f "$PREFIX-storage.tar.gz" ] && storage_enabled && echo ' and the storage volume') with $NAME"
if [ "$ASSUME_YES" -ne 1 ]; then
    [ -t 0 ] || die "no terminal to confirm: pass --yes to restore without a question"
    read -r -p "Type the database name ($DB) to confirm: " answer
    [ "$answer" = "$DB" ] || die "not confirmed, nothing changed"
fi

if [ "$BACKUP_MODE" = compose ]; then
    if [ "${SKIP_SAFETY_BACKUP:-0}" != 1 ]; then
        log "Safety backup of the current state first (in $BACKUP_DIR/pre-restore)"
        BACKUP_DIR="$BACKUP_DIR/pre-restore" BACKUP_RETENTION_DAYS=0 "$SCRIPT_DIR/backup.sh" >/dev/null
    fi
    compose exec -T web php artisan down --retry=60 >&2 || log "could not enable maintenance mode, going on"
fi

started=$(date +%s)
log "Recreating database $DB"
# shellcheck disable=SC2016  # backquotes are MySQL identifier quotes, not a command substitution
printf 'DROP DATABASE IF EXISTS `%s`; CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n' \
    "$DB" "$DB" | run_sql
gunzip -c "$PREFIX-db.sql.gz" | run_sql "$DB"
log "Database restored in $(( $(date +%s) - started )) s"

if [ -f "$PREFIX-storage.tar.gz" ] && storage_enabled; then
    storage_started=$(date +%s)
    restore_storage < "$PREFIX-storage.tar.gz"
    log "Storage restored in $(( $(date +%s) - storage_started )) s"
fi

if [ "$BACKUP_MODE" = compose ]; then
    compose exec -T web php artisan up >&2 || true
    # Workers keep connections and caches from before the restore.
    compose restart websocket reverb scheduler >&2
fi

log "Restore of $NAME done in $(( $(date +%s) - started )) s. Now run the checks of docs/RUNBOOK.md."
