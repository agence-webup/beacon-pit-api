# shellcheck shell=bash disable=SC2016  # single-quoted scripts are expanded by the container shell, on purpose
# Shared by scripts/backup.sh and scripts/restore.sh (sourced, not run). Settings, all optional:
#
#   BACKUP_MODE   compose (default): the compose.prod.yaml stack, through `docker compose exec`
#                 container: a MySQL container named MYSQL_CONTAINER (e.g. a test container), through `docker exec`
#                 host: a MySQL server reached with the local mysql/mysqldump clients (DB_HOST, DB_PORT, ...)
#   COMPOSE_FILE  compose file of the compose mode (default: compose.prod.yaml of this repository)
#   COMPOSE_PROJECT_DIR  its project directory, if not the directory of COMPOSE_FILE (where .env is read)
#   MYSQL_CONTAINER  container of the container mode
#   DB_DATABASE   database to save or restore (default: MYSQL_DATABASE of the container, or required in host mode)
#   DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD   host mode only (defaults 127.0.0.1, 3306, root, empty)
#   STORAGE_DIR   container and host modes: local directory saved as the storage volume (skipped when unset).
#                 In compose mode the storage volume is read through the web container (/app/storage).
#   BACKUP_DIR    where the backup sets live (default ./backups, relative to the current directory)

BACKUP_MODE="${BACKUP_MODE:-compose}"
COMPOSE_FILE="${COMPOSE_FILE:-$SCRIPT_DIR/../compose.prod.yaml}"
BACKUP_DIR="${BACKUP_DIR:-./backups}"
# framework/ holds caches, sessions and compiled views: rebuilt on start, not worth saving.
STORAGE_EXCLUDES=(--exclude=./framework)

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }
die() { log "ERROR: $*"; exit 1; }

compose() { docker compose -f "$COMPOSE_FILE" ${COMPOSE_PROJECT_DIR:+--project-directory "$COMPOSE_PROJECT_DIR"} "$@"; }

sha256() {
    if command -v sha256sum >/dev/null; then sha256sum "$@"; else shasum -a 256 "$@"; fi
}

sha256_check() {
    if command -v sha256sum >/dev/null; then sha256sum -c "$@"; else shasum -a 256 -c "$@"; fi
}

# Runs a shell command inside the MySQL container, where the root password is in the environment.
in_mysql() {
    case "$BACKUP_MODE" in
        compose) compose exec -T mysql sh -c "$@" ;;
        container) docker exec -i "${MYSQL_CONTAINER:?Set MYSQL_CONTAINER}" sh -c "$@" ;;
        *) die "in_mysql is not available in $BACKUP_MODE mode" ;;
    esac
}

database_name() {
    if [ -n "${DB_DATABASE:-}" ]; then echo "$DB_DATABASE"; return; fi
    [ "$BACKUP_MODE" != host ] || die "Set DB_DATABASE"
    in_mysql 'printf %s "$MYSQL_DATABASE"'
}

# mysqldump of one database on stdout. --single-transaction: a consistent InnoDB snapshot without locking the tables.
dump_database() {
    local db="$1"
    local options='--single-transaction --quick --routines --triggers --events --no-tablespaces --set-gtid-purged=OFF'
    if [ "$BACKUP_MODE" = host ]; then
        # shellcheck disable=SC2086
        MYSQL_PWD="${DB_PASSWORD:-}" mysqldump -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" \
            -u "${DB_USERNAME:-root}" $options "$db"
    else
        in_mysql "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysqldump -u root $options \"$db\""
    fi
}

# Runs the SQL read on stdin, in the given database (or none).
run_sql() {
    local db="${1:-}"
    if [ "$BACKUP_MODE" = host ]; then
        MYSQL_PWD="${DB_PASSWORD:-}" mysql -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "${DB_USERNAME:-root}" \
            ${db:+"$db"}
    else
        in_mysql "MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -u root ${db:+\"$db\"}"
    fi
}

# Archive of the storage volume on stdout (gzip).
dump_storage() {
    if [ "$BACKUP_MODE" = compose ]; then
        compose exec -T web tar -C /app/storage "${STORAGE_EXCLUDES[@]}" -czf - .
    else
        tar -C "$STORAGE_DIR" "${STORAGE_EXCLUDES[@]}" -czf - .
    fi
}

# Replaces the storage content (framework/ left alone) with the archive read on stdin.
restore_storage() {
    local script='cd "$1" && find . -mindepth 1 -maxdepth 1 ! -name framework -exec rm -rf {} + && tar -xzf - -C .'
    if [ "$BACKUP_MODE" = compose ]; then
        compose exec -T web sh -c "$script" sh /app/storage
    else
        mkdir -p "$STORAGE_DIR"
        sh -c "$script" sh "$STORAGE_DIR"
    fi
}

storage_enabled() {
    [ "$BACKUP_MODE" = compose ] || [ -n "${STORAGE_DIR:-}" ]
}
