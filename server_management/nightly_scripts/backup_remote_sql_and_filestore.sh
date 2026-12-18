#!/usr/bin/env bash
# Remote SQL + filestore backup from HeuristRef to Huma-Num.
set -Eeuo pipefail
umask 002

MAIL_TO="ian.johnson.heurist@gmail.com"
MYSQL_LOGIN_PATH="heurist-backup"
DB_PREFIX="hdb_"
LOCAL_FILESTORE_BASE="/var/www/html/HEURIST/HEURIST_FILESTORE"
REMOTE_USER="dbtunnel"
REMOTE_HOST="heurist.huma-num.fr"
REMOTE_BASE="/data/HEURIST_FILESTORE/_DBS_FROM_REMOTES"
SSH_KEY="/home/tunnel/.ssh/dbtunnel_ed25519"

LOG_DIR="/var/log/heurist"
LOG_FILE="${LOG_DIR}/backup_remote_sql_and_filestore_$(date +%Y%m%d).log"
CURRENT_STEP="initialisation"
TMP_DUMP=""

send_failure_email() {
    local status="${1:-1}"
    local message="${2:-Backup failed before logging was initialised.}"
    if command -v mail >/dev/null 2>&1; then
        printf '%s\n\nHost: %s\nLog: %s\n\n' "$message" "$(hostname -f 2>/dev/null || hostname)" "$LOG_FILE" |
            mail -s "Remote SQL and filestore backup FAILED on $(hostname -s)" "$MAIL_TO" || true
    fi
    return "$status"
}

# Create and validate the common log directory before redirecting output.
if ! mkdir -p "$LOG_DIR"; then
    echo "ERROR: Cannot create $LOG_DIR" >&2
    send_failure_email 1 "Cannot create backup log directory $LOG_DIR."
    exit 1
fi
if ! chown root:heurist "$LOG_DIR" || ! chmod 2775 "$LOG_DIR" || [[ ! -w "$LOG_DIR" ]]; then
    echo "ERROR: Cannot set root:heurist ownership/permissions or write to $LOG_DIR" >&2
    send_failure_email 1 "Cannot set root:heurist ownership/permissions or write to $LOG_DIR."
    exit 1
fi
if ! touch "$LOG_FILE" || ! chown root:heurist "$LOG_FILE" || ! chmod 0664 "$LOG_FILE"; then
    echo "ERROR: Cannot create or prepare log file $LOG_FILE" >&2
    send_failure_email 1 "Cannot create or prepare log file $LOG_FILE."
    exit 1
fi
exec > >(tee -a "$LOG_FILE") 2>&1

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] [heurist_backup] $*"; }
fail() { log "ERROR: $*"; exit 1; }

cleanup() {
    [[ -z "$TMP_DUMP" ]] || rm -f -- "$TMP_DUMP"
}
on_exit() {
    local status=$?
    trap - EXIT
    cleanup
    if (( status != 0 )); then
        log "BACKUP FAILED (exit status ${status}; step: ${CURRENT_STEP})."
        if command -v mail >/dev/null 2>&1; then
            mail -s "Remote SQL and filestore backup FAILED on $(hostname -s)" "$MAIL_TO" < "$LOG_FILE" || true
        fi
    else
        log "Backup run finished successfully."
    fi
    exit "$status"
}
trap on_exit EXIT

log "Starting remote backup run."
CURRENT_STEP="pre-flight checks"
for cmd in mysql mysqldump gzip rsync ssh; do
    command -v "$cmd" >/dev/null 2>&1 || fail "Required command not found: $cmd"
done
[[ -d "$LOCAL_FILESTORE_BASE" ]] || fail "Local filestore base does not exist: $LOCAL_FILESTORE_BASE"
[[ -r "$SSH_KEY" ]] || fail "SSH key is not readable: $SSH_KEY"

CURRENT_STEP="MySQL connection and database discovery"
mysql --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 -N -e "SELECT 1" >/dev/null ||
    fail "Cannot connect to MySQL using login path $MYSQL_LOGIN_PATH."
DBS="$(mysql --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 --batch --skip-column-names \
    -e "SHOW DATABASES LIKE '${DB_PREFIX}%';")" || fail "Could not enumerate databases."
[[ -n "$DBS" ]] || fail "No databases found with prefix ${DB_PREFIX}."

CURRENT_STEP="remote destination check"
ssh -i "$SSH_KEY" -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=30 \
    "${REMOTE_USER}@${REMOTE_HOST}" "mkdir -p '$REMOTE_BASE'" ||
    fail "Cannot access or create remote destination ${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_BASE}"

# The daily log is also the resume record. Only the explicit completion line
# causes a database to be skipped. A new date means a new log and a fresh run.
completed_today() {
    local db="$1"
    grep -Fq "] ${db}: database dump and filestore transfer completed." "$LOG_FILE"
}

TOTAL=0
SKIPPED=0
COMPLETED=0
FAILED=0

while IFS= read -r DB; do
    [[ -n "$DB" ]] || continue
    ((TOTAL += 1))

    if completed_today "$DB"; then
        log "Skipping ${DB}: already completed successfully today."
        ((SKIPPED += 1))
        continue
    fi

    CURRENT_STEP="dumping ${DB}"
    SHORT_NAME="${DB#"$DB_PREFIX"}"
    LOCAL_DIR="${LOCAL_FILESTORE_BASE}/${SHORT_NAME}/"
    BACKUP_DIR="${LOCAL_DIR}backup"
    DUMP_FILE="${BACKUP_DIR}/${DB}.sql.gz"

    [[ -d "$LOCAL_DIR" ]] || fail "Filestore directory is missing for ${DB}: ${LOCAL_DIR}"
    mkdir -p "$BACKUP_DIR" || fail "Cannot create backup directory: ${BACKUP_DIR}"

    log "Dumping ${DB} to ${DUMP_FILE}"
    TMP_DUMP="$(mktemp "${BACKUP_DIR}/.${DB}.sql.gz.XXXXXX")" ||
        fail "Cannot create temporary dump for ${DB}."
    mysqldump --login-path="$MYSQL_LOGIN_PATH" --connect-timeout=15 \
        --single-transaction --routines --triggers --events "$DB" | gzip -c > "$TMP_DUMP" ||
        fail "mysqldump/gzip failed for ${DB}."
    [[ -s "$TMP_DUMP" ]] || fail "Dump file is empty for ${DB}."
    gzip -t "$TMP_DUMP" || fail "Compressed dump validation failed for ${DB}."
    mv -f -- "$TMP_DUMP" "$DUMP_FILE" || fail "Cannot install verified dump for ${DB}."
    TMP_DUMP=""

    CURRENT_STEP="transferring ${DB}"
    REMOTE_DIR="${REMOTE_BASE}/${SHORT_NAME}/"
    MAX_RSYNC_ATTEMPTS=3
    RSYNC_ATTEMPT=1
    while true; do
        log "Rsync attempt ${RSYNC_ATTEMPT}/${MAX_RSYNC_ATTEMPTS}: ${LOCAL_DIR} -> ${REMOTE_DIR}"
        if rsync -az --no-perms --delete --omit-dir-times \
            -e "ssh -i ${SSH_KEY} -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=30 -o ServerAliveInterval=30 -o ServerAliveCountMax=3" \
            "$LOCAL_DIR" "${REMOTE_USER}@${REMOTE_HOST}:${REMOTE_DIR}"; then
            break
        fi
        if (( RSYNC_ATTEMPT >= MAX_RSYNC_ATTEMPTS )); then
            fail "Rsync failed for ${DB} after ${MAX_RSYNC_ATTEMPTS} attempts."
        fi
        log "WARNING: Rsync failed for ${DB}; retrying in 30 seconds."
        sleep 30
        ((RSYNC_ATTEMPT += 1))
    done

    log "${DB}: database dump and filestore transfer completed."
    ((COMPLETED += 1))
done <<< "$DBS"

log "Run summary: discovered=${TOTAL}, skipped_already_completed_today=${SKIPPED}, completed_this_run=${COMPLETED}, failed=${FAILED}."
log "All discovered databases are complete."
