#!/bin/sh

# @package     Heurist academic knowledge management system
# @link        http://HeuristNetwork.org
# @copyright   (C) 2005-2024 University of Sydney (C) 2025 - Ian Johnson and Heurist Network
# @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
# @license     http://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
# @version     7

# Licensed under the GNU License, Version 3.0 (the "License"); you may not use this file except in compliance
# with the License. You may obtain a copy of the License at http://www.gnu.org/licenses/gpl-3.0.txt
# Unless required by applicable law or agreed to in writing, software distributed under the License is
# distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied
# See the License for the specific language governing permissions and limitations under the License.

# Refresh one installed Heurist release using the reference server archives.
# Examples
#   ./update_heurist.sh h7-alpha sudo
#   ./update_heurist.sh h7-alpha dummy codeonly   # root cron, no sudo or TTY
#   ./update_heurist.sh heurist dummy codeonly    # production directory
#
# The second argument is the legacy privilege slot. Only "sudo" invokes
# sudo. "codeonly" in either optional slot skips the shared support bundles.
# This script also accepts its arguments when run with sh -s.
# Run it from outside the version directory and, for full updates, outside
# the shared support bundles. Publication replaces those directories.
#
# The version directory is replaced as a unit. The update leaves the site
# configuration, filestore and web aliases alone. Full updates overlay the
# three support bundles, preserving files absent from the incoming archives.

# Parse the complete update before running it, including when piped into
# sh. An interrupted download cannot execute a partial script.
{
set -eu

distribution=https://heuristref.net/HEURIST/DISTRIBUTION
install_root=/var/www/html/HEURIST
support_dir="$install_root/HEURIST_SUPPORT"
version=${1:-}
privilege=
codeonly=no

fail() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

# Use sudo only for privileged commands. This works from a file or stdin.
run() {
    if [ "$privilege" = sudo ]; then sudo -- "$@"; else "$@"; fi
}

[ "$#" -le 3 ] || fail "Usage: update_heurist.sh <version> [sudo|dummy] [codeonly]"
case "$version" in
    heurist|h[0-9]*) ;;
    *) fail "Supply a version such as h7-alpha or heurist." ;;
esac
case "$version" in
    *[!A-Za-z0-9._-]*|*..*|*.tar.bz2) fail "Invalid archive name: $version" ;;
esac
[ "${2:-}" != sudo ] || privilege=sudo
case "${2:-}:${3:-}" in
    codeonly:*|*:codeonly) codeonly=yes ;;
esac
case "${3:-}" in ''|codeonly) ;; *) fail "The third argument must be codeonly." ;; esac

[ "$(run id -u)" = 0 ] || fail "Run as root or supply sudo as the second argument."
run test -d "$install_root" || fail "Install Heurist before running this updater."
run test ! -L "$install_root/$version" ||
    fail "$install_root/$version is a symlink. Update its actual version directory."
if run test -e "$install_root/$version"; then
    run test -d "$install_root/$version" || fail "Version path is not a directory: $version"
fi
run test -d "$support_dir" && run test ! -L "$support_dir" ||
    fail "Expected an existing HEURIST_SUPPORT directory."

# A child process cannot move its caller's shell to the replacement directory.
# Check the physical path so entry through a web alias is covered as well.
caller_dir=$(pwd -P) || fail "Re-enter an existing directory with cd /var/www/html/HEURIST and retry."
physical_root=$(cd -P -- "$install_root" && pwd -P) ||
    fail "Cannot resolve the Heurist installation directory."
case "$caller_dir/" in
    "$physical_root/$version/"*)
        fail "Run cd /var/www/html/HEURIST before updating $version."
        ;;
    "$physical_root/HEURIST_SUPPORT/external_h5/"*|"$physical_root/HEURIST_SUPPORT/vendor/"*|"$physical_root/HEURIST_SUPPORT/help/"*)
        [ "$codeonly" = yes ] || fail "Run cd /var/www/html/HEURIST before running a full update."
        ;;
esac

# Apply the same root:heurist policy as the installer's setPermissions.sh
# when the group is configured. Retain the legacy web-account ownership on
# older installations without the group. Only the staged update is scanned.
if getent group heurist >/dev/null; then
    owner=root:heurist
else
    owner=
    for account in apache nginx www-data; do
        if id "$account" >/dev/null 2>&1; then owner=$account; break; fi
    done
    [ -n "$owner" ] || fail "Create the heurist group or configure a web service account."
    printf 'Using legacy ownership %s because the heurist group is absent.\n' "$owner" >&2
fi

# All versions share the support bundles. Use the same lock directory as
# the h7dev updater so only one update can publish at a time.
lock="$install_root/.heurist-install.lock"
stage=
published=
committed=no
run mkdir -- "$lock" || fail "Could not acquire the update lock at $lock."

# Restore any paths already put aside if publication fails. Keep staging
# intact if restoration itself fails, so the old files can be recovered.
cleanup() {
    status=$?
    trap - EXIT HUP INT TERM
    recovered=yes
    if [ "$committed" = no ]; then
        for path in $published; do
            if run test -e "$stage/backup/$path"; then
                if ! run rm -rf -- "$install_root/$path" ||
                   ! run mv -T -- "$stage/backup/$path" "$install_root/$path"; then
                    recovered=no
                fi
            elif ! run test -e "$stage/ready/$path"; then
                run rm -rf -- "$install_root/$path" || recovered=no
            fi
        done
    fi
    if [ "$recovered" = yes ]; then
        [ -z "$stage" ] || run rm -rf -- "$stage" || status=1
    else
        printf 'Restore the previous files from %s/backup before retrying.\n' "$stage" >&2
        status=1
    fi
    run rmdir -- "$lock" || status=1
    exit "$status"
}
trap cleanup EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM
stage=$(run mktemp -d "$install_root/.heurist-update.XXXXXXXX")
run mkdir -p -- "$stage/unpacked" "$stage/ready/HEURIST_SUPPORT" "$stage/backup/HEURIST_SUPPORT"

# Download once over HTTPS and unpack privately. GNU tar checks the stream
# during extraction. The caller checks the files needed by each package.
# Show progress on a terminal and keep cron output free of progress bars.
fetch() {
    package=$1
    url=$2
    printf 'Fetching %s\n' "$url"
    if [ -t 2 ]; then set -- --progress-bar; else set -- --silent; fi
    run curl "$@" --fail --show-error --location --proto '=https' --proto-redir '=https' \
        --connect-timeout 20 --max-time 1800 --retry 2 \
        --output "$stage/package.tar.bz2" "$url"
    run tar --no-same-owner --no-same-permissions -xjf "$stage/package.tar.bz2" -C "$stage/unpacked"
    run rm -- "$stage/package.tar.bz2"
    run test -d "$stage/unpacked/$package" && run test ! -L "$stage/unpacked/$package" ||
        fail "Missing package directory: $package"
}

# Match the permissions policy on new code and support files only. Preserve
# the legacy writable modes where the host has no heurist group.
set_code_permissions() {
    tree=$1
    run chown -hR -- "$owner" "$tree"
    if [ "$owner" = root:heurist ]; then
        run find -P "$tree" -type d -exec chmod 2750 -- {} +
        run find -P "$tree" -type f -exec chmod 0640 -- {} +
    else
        run chmod -R ug+rwX -- "$tree"
    fi
}

fetch "$version" "$distribution/$version.tar.bz2"
for required in index.php configIni.php autoload.php hserv/controller/index.php; do
    run test -s "$stage/unpacked/$version/$required" || fail "Incomplete build: missing $required"
done
for required in admin hclient hserv; do
    run test -d "$stage/unpacked/$version/$required" || fail "Incomplete build: missing $required"
done
run mv -T -- "$stage/unpacked/$version" "$stage/ready/$version"

for bundle in external_h5 vendor help; do
    if [ "$codeonly" = no ]; then
        fetch "$bundle" "$distribution/HEURIST_SUPPORT/$bundle.tar.bz2"
        [ -n "$(run ls -A -- "$stage/unpacked/$bundle")" ] || fail "Empty support package: $bundle"
        if [ "$bundle" = vendor ]; then
            run test -s "$stage/unpacked/vendor/autoload.php" || fail "Missing vendor/autoload.php"
        fi
        # Overlay the incoming files on a staged copy, as the old updater
        # did on the live tree. Replace an existing file or link as a unit.
        run test ! -L "$support_dir/$bundle" || fail "Support bundle is a symlink: $bundle"
        if run test -d "$support_dir/$bundle"; then
            run cp -a -- "$support_dir/$bundle" "$stage/ready/HEURIST_SUPPORT/$bundle"
            run cp -a --remove-destination -- "$stage/unpacked/$bundle/." "$stage/ready/HEURIST_SUPPORT/$bundle/"
        else
            run mv -T -- "$stage/unpacked/$bundle" "$stage/ready/HEURIST_SUPPORT/$bundle"
        fi
        set_code_permissions "$stage/ready/HEURIST_SUPPORT/$bundle"
    else
        run test -d "$support_dir/$bundle" || fail "Missing installed support bundle: $bundle. Run a full update."
    fi

    case "$bundle" in external_h5) link=external ;; *) link=$bundle ;; esac
    run ln -sfnT -- "../HEURIST_SUPPORT/$bundle" "$stage/ready/$version/$link"
done
set_code_permissions "$stage/ready/$version"

# Renaming within the existing tree keeps each directory intact. Keep old paths in the
# private staging area until the entire update succeeds. A full update
# publishes the shared bundles before the new application version.
publish() {
    path=$1
    published="$path $published"
    if run test -e "$install_root/$path"; then
        run mv -T -- "$install_root/$path" "$stage/backup/$path"
    fi
    run mv -T -- "$stage/ready/$path" "$install_root/$path"
}

if [ "$codeonly" = no ]; then
    for bundle in external_h5 vendor help; do publish "HEURIST_SUPPORT/$bundle"; done
fi
publish "$version"
for required in index.php configIni.php autoload.php hserv/controller/index.php; do
    run test -s "$install_root/$version/$required" ||
        fail "Published version is incomplete: missing $required"
done
committed=yes
printf 'Heurist update installed in %s/%s\n' "$install_root" "$version"
}
