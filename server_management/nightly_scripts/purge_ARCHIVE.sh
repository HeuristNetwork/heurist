#!/bin/bash

# Purge dated SQL backups in ARCHIVE, retaining the newest backup for each
# database and calendar month. Leave recent backups in place for daily recovery.
# Run from root's crontab so missing directories can be created as root:heurist.

# Prefer /data when it exists. Otherwise use /srv, including on a server
# where neither base directory exists yet. The creation step also creates
# the /srv parent if needed.
if [[ -d /data ]]; then
    backup_base=/data
else
    backup_base=/srv
fi
BACKUP_DIR="$backup_base/BACKUP"
ARCHIVE_DIR="$BACKUP_DIR/ARCHIVE"

# Set ownership and mode only on newly created backup directories. Stop
# before purging if either directory cannot be created or entered.
for directory in "$BACKUP_DIR" "$ARCHIVE_DIR"; do
    if [[ ! -d "$directory" ]]; then
        install -d -o root -g heurist -m 0750 -- "$directory" || exit 1
    fi
done

cd -- "$ARCHIVE_DIR" || exit 1

# Match only regular, dated backup files. The undated archive copies and
# other files are outside this retention policy. The Bash glob preserves
# spaces and punctuation in database names without parsing ls output.
export LC_ALL=C
shopt -s nullglob
backup_files=(hdb_*.sql.bz2.*)
backup_pattern='^(hdb_.*)\.sql\.bz2\.([0-9]{4}-(0[1-9]|1[0-2]))-(0[1-9]|[12][0-9]|3[01])$'
declare -A kept_months=()
found_backup=0
status=0

# Walk the sorted filenames in reverse. For each database and month, the
# first dated file is the newest by filename, regardless of modification time.
for ((index = ${#backup_files[@]} - 1; index >= 0; index--)); do
    file=${backup_files[index]}
    if [[ ! -f "$file" || -L "$file" || ! "$file" =~ $backup_pattern ]]; then
        continue
    fi

    found_backup=1
    month_key="${BASH_REMATCH[1]}:${BASH_REMATCH[2]}"
    if [[ -z "${kept_months[$month_key]:-}" ]]; then
        kept_months["$month_key"]=1
        printf 'Keeping: %s\n' "$file"
        continue
    fi

    # Preserve the original find -mtime +10 rule. It matches files whose
    # modification age is at least 11 full 24-hour periods.
    if ! find "./$file" -maxdepth 0 -type f -mtime +10 -delete -printf 'Deleted: %f\n'; then
        status=1
    fi
done

if (( status != 0 )); then
    printf 'Archive cleanup had errors in %s\n' "$ARCHIVE_DIR" >&2
elif (( found_backup == 0 )); then
    printf 'No dated database backup files found in %s\n' "$ARCHIVE_DIR"
else
    printf 'Cleanup completed in %s\n' "$ARCHIVE_DIR"
fi
exit "$status"
