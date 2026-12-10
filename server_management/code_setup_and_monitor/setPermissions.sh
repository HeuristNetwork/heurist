#!/usr/bin/env bash

# NOTE: a copy of this script is included in the HeuristRef.net DISTRIBUTION directory as a 
# precaution agaist a sneaky code change in the repository which might pass unnoticed.
# If the permissions are to be changed, update the file there.

# setPermisisons.sh : traverse the HEURIST  and HEURIST_FIELSTORE directories 
# setting permissions on all files and directories. Called by install and update
# scripts and nightly to ensure any permission errors are fixed.

# heurist group contains apache and server admins/trusted staff
# HEURIST directories are owned by root and read only and traversable to heurist group
# HEURIST_FILESTORE is owned by root and r-w-x to heurist group

# copyright (C) 2024 onwards Heurist Network
# license https://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
# author Ian Johnson <ian.johnson.heurist@gmail.com>

 
# Stop on a failed command, an unset variable, or a failed pipeline component.
set -euo pipefail

HeuristDir=/var/www/html/HEURIST

# Resolve the filestore whether it is a directory or a symlink.
store=$(realpath -e -- "$HeuristDir/HEURIST_FILESTORE")

# Check the expected layout before changing permissions.
[[ -d "$HeuristDir/heurist" && -d "$store" && "$store" == */HEURIST_FILESTORE ]] || {
    echo 'Unexpected Heurist application or filestore path' >&2
    exit 1
}

set_permissions() {
    # Arguments are the tree to scan, the path to skip, and the two modes.
    local tree=$1 exclude=$2 dir_mode=$3 file_mode=$4

    # -P avoids following symlinks, -xdev stays on one filesystem,
    # and -prune skips the excluded path and its contents.
    find -P "$tree" -xdev -path "$exclude" -prune -o \
        -type d -exec bash -c '
            # Read the directory mode and leave only paths in "$@".
            mode=$1
            shift
            chown -h root:heurist -- "$@" && chmod "$mode" -- "$@"
        ' _ "$dir_mode" {} + -o \
        -type f -exec bash -c '
            # Read the file mode and leave only paths in "$@".
            mode=$1
            shift
            chown -h root:heurist -- "$@" && chmod "$mode" -- "$@"
        ' _ "$file_mode" {} +
}

# set_permissions arguments are the tree to scan, the path to skip, and the two modes.
# local tree=$1 exclude=$2 dir_mode=$3 file_mode=$4

# Application (HEURIST directory): heurist can list and traverse directories and read files.
set_permissions "$HeuristDir" "$HeuristDir/HEURIST_FILESTORE" 2750 0640

# Filestore (HEURIST_FILESTORE): heurist can also write. Skip the remote-backup tree.
set_permissions "$store" "$store/_DBS_FROM_REMOTES" 2770 0660

# 2750 gives heurist group read and traverse access. 2770 adds group write access.
# Both set the setgid bit so new entries inherit the heurist group.
