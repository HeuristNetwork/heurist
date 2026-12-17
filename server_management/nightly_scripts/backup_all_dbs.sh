#!/bin/bash
#
# Backup all Heurist databases to /srv/BACKUP
# Revised December 2026
#

set -uo pipefail

BACKUP_DIR="/srv/BACKUP"
LOG_FILE="$BACKUP_DIR/backup_failure_log.txt"
LOGIN_PATH="heurist-root"

umask 022

# Check backup directory
if [[ ! -d "$BACKUP_DIR" || ! -w "$BACKUP_DIR" ]]; then
    echo "ERROR: Backup directory unavailable or not writable: $BACKUP_DIR" >&2
    exit 1
fi

# Start a fresh report for this run
: > "$LOG_FILE" || exit 1

log() {
    echo "$*" | tee -a "$LOG_FILE"
}

log "------------------------------------------------------------"
log "Database backup started: $(date '+%d-%m-%Y %H:%M:%S')"
log ""

# Check MySQL connectivity and retrieve database list.
# -N suppresses the column heading.
if ! DB_LIST=$(/usr/bin/mysql \
    --login-path="$LOGIN_PATH" \
    --batch --skip-column-names \
    -e "SELECT schema_name
        FROM information_schema.schemata
        WHERE schema_name LIKE 'hdb_%'
        ORDER BY schema_name" 2>> "$LOG_FILE"); then

    log "FATAL ERROR: Cannot connect to MySQL or retrieve database list."
    exit 1
fi

if [[ -z "$DB_LIST" ]]; then
    log "FATAL ERROR: No Heurist databases found. No backups attempted."
    exit 1
fi

TOTAL=0
SUCCESS=0
FAILURES=0

while IFS= read -r DB; do

    [[ -z "$DB" ]] && continue

    TOTAL=$((TOTAL + 1))

    FINAL_FILE="$BACKUP_DIR/$DB.sql.bz2"

    # Temporary files are in the same filesystem as the final backup.
    TMP_FILE=$(mktemp "$BACKUP_DIR/.backup.XXXXXX") || {
        log "$DB: FAILURE - Cannot create temporary backup file."
        FAILURES=$((FAILURES + 1))
        continue
    }

    ERR_FILE=$(mktemp "$BACKUP_DIR/.backup-errors.XXXXXX") || {
        log "$DB: FAILURE - Cannot create temporary error file."
        rm -f "$TMP_FILE"
        FAILURES=$((FAILURES + 1))
        continue
    }

    log "Backing up $DB ..."

    # pipefail ensures that a mysqldump failure is not hidden
    # by a successful bzip2 process.
    if /usr/bin/mysqldump \
        --login-path="$LOGIN_PATH" \
        --single-transaction \
        --routines \
        --triggers \
        --events \
        --no-create-db \
        --skip-add-drop-table \
        --skip-dump-date \
        "$DB" 2>"$ERR_FILE" |
        /usr/bin/bzip2 2>>"$ERR_FILE" > "$TMP_FILE"; then

        # Verify that the compressed dump exists and is valid.
        if [[ -s "$TMP_FILE" ]] &&
           /usr/bin/bzip2 -t "$TMP_FILE" 2>>"$ERR_FILE"; then

            if mv -f -- "$TMP_FILE" "$FINAL_FILE"; then
                SIZE=$(stat -c '%s' "$FINAL_FILE")
                log "$DB: SUCCESS (${SIZE} bytes)"
                SUCCESS=$((SUCCESS + 1))
            else
                log "$DB: FAILURE - Cannot install completed backup."
                FAILURES=$((FAILURES + 1))
            fi

        else
            log "$DB: FAILURE - Empty or invalid compressed dump."
            FAILURES=$((FAILURES + 1))
        fi

    else
        log "$DB: FAILURE - mysqldump or bzip2 returned an error."
        FAILURES=$((FAILURES + 1))
    fi

    # Include diagnostic output only when something failed.
    if [[ "$FAILURES" -gt 0 ]] && [[ -s "$ERR_FILE" ]]; then
        if [[ "$SUCCESS" -lt "$TOTAL" ]]; then
            cat "$ERR_FILE" >> "$LOG_FILE"
        fi
    fi

    rm -f "$TMP_FILE" "$ERR_FILE"

done <<< "$DB_LIST"

log ""
log "============================================================"
log "Backup completed: $(date '+%d-%m-%Y %H:%M:%S')"
log "Databases found: $TOTAL"
log "Archived successfully: $SUCCESS"
log "Backup failures: $FAILURES"
log "============================================================"

if [[ "$FAILURES" -gt 0 ]]; then
    exit 1
fi

exit 0
