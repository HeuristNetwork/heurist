#!/bin/bash

SERVER="$1"
shift

SCRIPT=$(basename "$1")
shift

OUTPUT=$(mktemp)

trap 'rm -f "$OUTPUT"' EXIT

"$@" >"$OUTPUT" 2>&1
STATUS=$?

if [ "$STATUS" -ne 0 ]; then
    SUBJECT="[$SERVER] $SCRIPT - ERROR ($STATUS)"
else
    SUBJECT="[$SERVER] $SCRIPT"
fi

if [ -s "$OUTPUT" ] || [ "$STATUS" -ne 0 ]; then
    mail -s "$SUBJECT" "$MAILTO" < "$OUTPUT"
fi

exit "$STATUS"