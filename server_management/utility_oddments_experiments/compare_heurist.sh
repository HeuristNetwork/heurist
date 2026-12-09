#!/usr/bin/env bash
# Compare regular files recursively using GNU find, sort, stat and diff.
# Names containing DeepWiki (case-insensitive) and their contents are excluded.
# Whitespace and blank-line-only changes are ignored. Symlink directories
# are not traversed (avoids following a shared filestore outside the trees).
# Exit codes: 0 = identical, 1 = differences, 2 = error.
set -u
export LC_ALL=C
usage() {
    echo "Usage: $0 [LEFT_DIRECTORY RIGHT_DIRECTORY]"
    echo "Default: /var/www/html/HEURIST/h7-alpha /var/www/html/HEURIST/h7-ij"
}
if [[ $# -eq 1 && ( $1 == --help || $1 == -h ) ]]; then usage; exit 0; fi
if [[ $# -ne 0 && $# -ne 2 ]]; then usage >&2; exit 2; fi
left=${1:-/var/www/html/HEURIST/h7-alpha}
right=${2:-/var/www/html/HEURIST/h7-ij}
for command in find sort stat diff mktemp; do
    command -v "$command" >/dev/null || { echo "Missing command: $command" >&2; exit 2; }
done
for dir in "$left" "$right"; do
    [[ -d $dir ]] || { echo "Directory not found: $dir" >&2; exit 2; }
done
left=$(cd -- "$left" && pwd -P) || exit 2
right=$(cd -- "$right" && pwd -P) || exit 2
left_name=${left##*/}
right_name=${right##*/}
tmp=$(mktemp -d) || exit 2
trap 'rm -rf -- "$tmp"' EXIT
trap 'exit 2' HUP INT TERM
# NUL delimiters preserve spaces, tabs and newlines in filenames.
find "$left" -iname '*deepwiki*' -prune -o -type f -printf '%P\0' > "$tmp/left" || exit 2
find "$right" -iname '*deepwiki*' -prune -o -type f -printf '%P\0' > "$tmp/right" || exit 2
sort -zu "$tmp/left" "$tmp/right" > "$tmp/files" || exit 2
: > "$tmp/details"
count=0
errors=0
previous_directory=
have_group=0
metadata() {
    local root=$1 label=$2 relative=$3 path=$1/$3 size modified
    if [[ -f $path ]]; then
        size=$(stat -Lc '%s' -- "$path") || return 2
        modified=$(stat -Lc '%y' -- "$path") || return 2
        printf '%s | %s bytes | %s\n' "$label/$relative" "$size" "$modified"
    else
        printf '%s | MISSING (or not a regular file)\n' "$label/$relative"
    fi
}
printf 'Comparing: %s\n      with: %s\n' "$left" "$right"
printf 'Ignoring whitespace and blank-line-only changes. Regular files only. DeepWiki names/subtrees excluded.\n\n'
printf '=== FILES WITH DIFFERENCES: path/name | size | modification date ===\n'
while IFS= read -r -d '' relative; do
    a=$left/$relative
    b=$right/$relative
    status='CHANGED'
    if [[ -f $a && -f $b ]]; then
        diff -U 2 -w -B --label "$left_name/$relative" --label "$right_name/$relative" -- "$a" "$b" > "$tmp/current" 2> "$tmp/current-error"
        rc=$?
    elif [[ -f $a ]]; then
        status="ONLY IN $left_name"
        rc=1
    else
        status="ONLY IN $right_name"
        rc=1
    fi
    if [[ $rc -gt 1 ]]; then
        # Some diff versions return 2 for binary differences. LC_ALL=C
        # makes this diagnostic predictable; retain genuine errors below.
        if [[ ! -s $tmp/current-error ]] &&
           IFS= read -r diagnostic < "$tmp/current" &&
           [[ $diagnostic == "Binary files "*" differ" ||
              $diagnostic == "Files "*" differ" ]]; then
            rc=1
        else
            status='COMPARISON ERROR'
            errors=$((errors + 1))
        fi
    fi
    [[ $rc -eq 0 ]] && continue
    count=$((count + 1))
    directory=${relative%/*}
    [[ $directory == "$relative" ]] && directory=.
    if [[ $have_group -eq 1 && $directory != "$previous_directory" ]]; then
        printf '\n'
    fi
    previous_directory=$directory
    have_group=1
    if [[ $status == "ONLY IN $left_name" ]]; then
        printf '%s only:  ' "$left_name"
        metadata "$left" "$left_name" "$relative" || errors=$((errors + 1))
    elif [[ $status == "ONLY IN $right_name" ]]; then
        printf '%s only:  ' "$right_name"
        metadata "$right" "$right_name" "$relative" || errors=$((errors + 1))
    else
        if [[ $status == 'COMPARISON ERROR' ]]; then
            printf 'COMPARISON ERROR: %s\n' "$relative"
        fi
        printf 'Changed:  '
        metadata "$left" "$left_name" "$relative" || errors=$((errors + 1))
        printf '          '
        metadata "$right" "$right_name" "$relative" || errors=$((errors + 1))
        {
            printf '\n=== %s: %s ===\n' "$status" "$relative"
            cat "$tmp/current" "$tmp/current-error"
        } >> "$tmp/details" || exit 2
    fi
done < "$tmp/files"
printf '\nTotal: %s differing or failed file paths; %s errors.\n' "$count" "$errors"
if [[ $count -eq 0 ]]; then exit 0; fi
if [[ -s $tmp/details ]]; then
    printf '\n=== DETAILED DIFFERENCES (two context lines; - left, + right) ===\n'
    cat "$tmp/details" || exit 2
fi
[[ $errors -gt 0 ]] && exit 2
exit 1
