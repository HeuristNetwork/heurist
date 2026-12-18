#!/usr/bin/env bash
# Local SQL-only backup of Heurist databases.
set -Eeuo pipefail
umask 002

MAIL_TO="ian.johnson.heurist@gmail.com"
BACKUP_DIR="/srv/BACKUP"
MYSQL_LOGIN_PATH="heurist-root"
DB_PREFIX="hdb_"

LOG_DIR="/var/log/heurist"
LOG_FILE="${LOG_DIR}/backup_local_sql_only_$(date +%Y%m%d).log"
CURRENT_STEP="initialisation"
TMP_DUMP=""

send_failure_email() {
    local message="${1:-Local SQL-only backup failed before logging was initialised.}"
    if command -v mail >/dev/null 2>&1; then
        printf '%s\n\nHost: %s\nLog: %s\n\n' "$message" "$(hostname -f 2>/dev/null || hostname)" "$LOG_FILE" |
            mail -s "Local SQL-only backup FAILED on $(hostname -s)" "$MAIL_TO" || true
    fi
}

if ! mkdir -p "$LOG_DIR"; then
    echo "ERROR: Cannot create $LOG_DIR" >&2
    send_failure_email "Cannot create backup log directory $LOG_DIR."
    exit 1
fi
if ! chown root:heurist "$LOG_DIR" || ! chmod 2775 "$LOG_DIR" || [[ ! -w "$LOG_DIR" ]]; then
    echo "ERROR: Cannot set root:heurist ownership/permissions or write to $LOG_DIR" >&2
    send_failure_email "Cannot set root:heurist ownership/permissions or write to $LOG_DIR."
    exit 1
fi
if ! touch "$LOG_FILE" || ! chown root:heurist "$LOG_FILE" || ! chmod 0664 "$LOG_FILE"; then
    echo "ERROR: Cannot create or prepare log file $LOG_FILE" >&2
    send_failure_email "Cannot create or prepare log file $LOG_FILE."
    exit 1
fi
exec > >(tee -a "$LOG_FILE") 2>&1

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] [local_sql_backup] $*"; }
fail() { log "ERROR: $*"; exit 1; }

cleanup() { [[ -z "$TMP_DUMP" ]] || rm -f -- "$TMP_DUMP"; }
on_exit() {
    local status=$?
    trap - EXIT
    cleanup
    if (( status != 0 )); then
        log "BACKUP FAILED (exit status ${status}; step: ${CURRENT_STEP})."
        if command -v mail >/dev/null 2>&1; then
            mail -s "Local SQL-only backup FAILED on $(hostname -s)" "$MAIL_TO" < "$LOG_FILE" || true
        fi
    else
        log "Local SQL-only backup run finished successfully."
    fi
    exit "$status"
}
trap on_exit EXIT

log "Starting local SQL-only backup."
CURRENT_STEP="pre-flight checks"
for cmd in mysql mysqldump bzip2; do
    command -v "$cmd" >/dev/null 2>&1 || fail "Required command not found: $cmd"
done
mkdir -p "$BACKUP_DIR" || fail "Cannot create backup directory: $BACKUP_DIR"
[[ -w "$BACKUP_DIR" ]] || fail "Backup directory is not writable: $BACKUP_DIR"

CURRENT_STEP="MySQL connection and database discovery"
mysql --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 -N -e "SELECT 1" >/dev/null ||
    fail "Cannot connect to MySQL using login path $MYSQL_LOGIN_PATH."
DBS="$(mysql --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 --batch --skip-column-names \
    -e "SHOW DATABASES LIKE '${DB_PREFIX}%';")" || fail "Could not enumerate databases."
[[ -n "$DBS" ]] || fail "No databases found with prefix ${DB_PREFIX}."

TOTAL=0
SUCCESS=0
FAILED=0
while IFS= read -r DB; do
    [[ -n "$DB" ]] || continue
    ((TOTAL += 1))
    CURRENT_STEP="dumping ${DB}"
    DUMP_FILE="${BACKUP_DIR}/${DB}.sql.bz2"
    log "Dumping ${DB} to ${DUMP_FILE}"
    TMP_DUMP="$(mktemp "${BACKUP_DIR}/.${DB}.sql.bz2.XXXXXX")" ||
        fail "Cannot create temporary dump for ${DB}."
    mysqldump --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 \
        --single-transaction --routines --triggers --events \
        --no-create-db --skip-add-drop-table --skip-dump-date "$DB" | bzip2 -c > "$TMP_DUMP" ||
        fail "mysqldump/bzip2 failed for ${DB}."
    [[ -s "$TMP_DUMP" ]] || fail "Dump file is empty for ${DB}."
    bzip2 -t "$TMP_DUMP" || fail "Compressed dump validation failed for ${DB}."
    mv -f -- "$TMP_DUMP" "$DUMP_FILE" || fail "Cannot install verified dump for ${DB}."
    TMP_DUMP=""
    log "${DB}: local SQL dump completed successfully."
    ((SUCCESS += 1))
done <<< "$DBS"

log "Run summary: discovered=${TOTAL}, successful=${SUCCESS}, failed=${FAILED}."
log "All local SQL dumps completed successfully."
