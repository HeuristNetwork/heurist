#!/bin/sh

# Copy the selected version to heurist and keep the previous version
# in heurist-prev.

set -eu

if [ "$#" -gt 1 ]; then
    printf 'Usage: %s [version-id]\n' "$0" >&2
    exit 1
fi

if [ "$#" -eq 1 ]; then
    version=$1
else
    printf 'Version ID (e.g. h7-alpha): ' >&2
    IFS= read -r version || exit 1
fi

case "$version" in
    ''|-*|*[!A-Za-z0-9._-]*|.|..|heurist|heurist-prev|heurist-temp)
        printf 'Invalid version ID: %s\n' "$version" >&2
        exit 1
        ;;
esac

cd /var/www/html/HEURIST

if [ ! -d "$version" ] || [ ! -d heurist ]; then
    printf 'Both %s and heurist must be directories in %s.\n' "$version" "$PWD" >&2
    exit 1
fi

rm -rf -- heurist-temp
mkdir -- heurist-temp
cp -R -- "$version/." heurist-temp/

rm -rf -- heurist-prev
mv -T -- heurist heurist-prev

if ! mv -T -- heurist-temp heurist; then
    printf 'Could not activate %s. Restoring the previous version.\n' "$version" >&2
    mv -T -- heurist-prev heurist
    exit 1
fi

printf 'Deployed %s to %s/heurist/.\n' "$version" "$PWD"

