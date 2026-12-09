#!/usr/bin/env bash

# Searches a given directory and subdirectories excluding symlinks for any occurrence of hx-alpha
# that is old alpha versions harcoded into filestore (or other directory)
# Run with:   sudo ./filesearch_hx-alpha.sh /var/www/html/HEURIST/HEURIST_FILESTORE/
# It takes a long time to run (hours? on Huma-Num, even though it doesn't process binary files)  


DIR="${1:-.}"
OUTPUT="$DIR/__filesearch.txt"
LAST_DIR=""

: > "$OUTPUT"

while IFS= read -r -d '' FILE; do
    [ "$FILE" = "$OUTPUT" ] && continue

    while IFS= read -r MATCH; do
        CURRENT_DIR="$(dirname "$FILE")"

        if [ "$CURRENT_DIR" != "$LAST_DIR" ]; then
            {
                echo "------------------------------------------------------------"
                echo ""
                echo "$CURRENT_DIR"
                echo ""

            } >> "$OUTPUT"
            LAST_DIR="$CURRENT_DIR"
        fi

        LINE_NUMBER="${MATCH%%:*}"
        LINE_TEXT="${MATCH#*:}"

        {
            echo "$(basename "$FILE")"
	    echo "$LINE_NUMBER"
            echo "$LINE_TEXT"
            echo
        } >> "$OUTPUT"

    done < <(grep -nIE 'h[0-9]-alpha' "$FILE" 2>/dev/null)

done < <(find "$DIR" -type f \
    ! -iname '*.jpg' ! -iname '*.jpeg' ! -iname '*.gif' \
    ! -iname '*.tif' ! -iname '*.tiff' ! -iname '*.png' \
    ! -iname '*.xls' ! -iname '*.xlsx' \
    ! -iname '*.doc' ! -iname '*.docx' -print0)

if [ -s "$OUTPUT" ]; then
    echo "see $OUTPUT" | mail -s "WARNING: hx-alpha encountered in Heurist filestore" "$EMAIL"
fi
