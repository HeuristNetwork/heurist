#!/usr/bin/env bash

# @package     Heurist academic knowledge management system
# @link        http://HeuristNetwork.org
# @copyright   (C) 2005-2023 University of Sydney, (C) 2024 onwards Heurist Network
# @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
# @license     http://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
# @version     7

# Licensed under the GNU License, Version 3.0 (the "License"); you may not use this file except in compliance
# with the License. You may obtain a copy of the License at http://www.gnu.org/licenses/gpl-3.0.txt
# Unless required by applicable law or agreed to in writing, software distributed under the License is
# distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied
# See the License for the specific language governing permissions and limitations under the License.

# Install a fresh Heurist instance from the Heurist Reference Server.
#
# Usage
#   bash install_heurist.sh h7-alpha sudo       # as a user with sudo access
#   bash install_heurist.sh h7-alpha            # as root
#   bash install_heurist.sh heurist sudo        # use the published production archive
#
# Before running
#   Configure Apache, PHP/PHP-FPM and the database for the selected Heurist
#   release. The separate server_management/code_setup/check_heurist_prereqs.sh
#   can help check packages. Check the PHP version and extensions used by the
#   web server and connectivity to the intended database from that runtime.
#
#   Create the "heurist" group and add the Apache and PHP-FPM service
#   accounts that need access, as well as trusted administrators as needed.
#   Restart affected services after changing group membership so workers
#   pick up the new groups. Check the actual service and pool accounts on
#   this host. The installer checks that the group exists.
#
#   Use /var/www/html as the web root, or configure Apache to expose the
#   paths below. The permissions helper currently uses this fixed path.
#   Configure Apache to follow the installer symlinks, serve index.html at
#   the switchboard, and honour the package's .htaccess files. The published
#   filestore template uses Options -Indexes and the legacy Deny directive.
#   On an SELinux-enforcing host, configure the appropriate file contexts
#   for PHP to read the application and write to the filestore.
#
# This installer is for a new instance. Use the existing update/deployment
# procedure for an installed server. It refuses to overwrite an existing
# HEURIST tree or any of the public paths it needs, including broken links.

set -Eeuo pipefail

distribution=https://heuristref.net/HEURIST/DISTRIBUTION
base_dir=/var/www/html
heurist_dir="$base_dir/HEURIST"

# Use the independently maintained distribution copy first. If it is
# absent, use the helper shipped with the selected application package.
permissions_path=server_management/setPermissions.sh
permissions_url="$distribution/setPermissions.sh"

# Explain a failed check and stop before proceeding.
fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

# Remove only the private staging area. A failure during installation may
# leave a partial tree. Report its location so it can be inspected safely.
cleanup() {
    local status=$?
    rm -rf -- "$work_dir" || printf 'Could not remove %s\n' "$work_dir" >&2
    if (( status != 0 )); then
        printf 'Installation stopped during %s.\n' "$stage" >&2
        if [[ "$installation_started" == yes ]]; then
            printf 'Inspect the partial installation at %s and any new web-root links before retrying.\n' "$heurist_dir" >&2
        fi
    fi
}

# Fetch an archive over HTTPS and unpack it into the specified staging
# directory. The GET itself checks whether the file is available. Tar must
# complete successfully before any part of the archive can be installed.
# Use the local umask and ownership while staging the archive.
download_archive() {
    local url=$1 destination=$2
    printf 'Downloading %s\n' "$url"
    curl --fail --show-error --progress-bar --location --proto '=https' --proto-redir '=https' \
        --connect-timeout 20 --retry 2 --output "$work_dir/package.tar.bz2" "$url"
    tar --no-same-owner --no-same-permissions -xjf "$work_dir/package.tar.bz2" -C "$destination"
    rm -- "$work_dir/package.tar.bz2"
}

# 1. Check the arguments, required tools and destination.
# A version is a single directory name, such as h7-alpha or h7.3.2.
# "heurist" is also accepted because the reference server publishes it.
if [[ ${1:-} == -h || ${1:-} == --help ]]; then
    printf 'Usage: bash %s <archive-name-without-.tar.bz2> [sudo]\n' "${0##*/}"
    exit 0
fi
if (( $# < 1 || $# > 2 )) || [[ $# == 2 && $2 != sudo ]]; then
    fail "Usage: bash ${0##*/} <archive-name-without-.tar.bz2> [sudo]"
fi
version=$1
[[ "$version" != *.tar.bz2 && ( "$version" == heurist || "$version" =~ ^h[0-9][A-Za-z0-9._-]*$ ) ]] ||
    fail "Supply the archive name without a path or .tar.bz2, for example h7-alpha."

# Run the whole installer as root when requested. This also lets the
# permissions helper assign root:heurist ownership consistently.
if (( EUID != 0 )); then
    [[ ${2:-} == sudo ]] || fail "Run as root or add 'sudo' as the second argument."
    command -v sudo >/dev/null || fail "sudo was requested but is unavailable."
    exec sudo -- bash "$0" "$version"
fi

for utility in bash curl tar bzip2 getent mktemp mkdir rm cp ln realpath find chown chmod; do
    command -v "$utility" >/dev/null || fail "Required command is missing: $utility"
done
getent group heurist >/dev/null ||
    fail "Create the heurist group and add the web service accounts before installing."
[[ -d "$base_dir" && -w "$base_dir" ]] || fail "Cannot write to $base_dir."

# Check both -e and -L so that a broken symlink also counts as occupied.
for path in "$heurist_dir" "$base_dir/heurist" "$base_dir/heurist_switchboard" "$base_dir/$version"; do
    [[ ! -e "$path" && ! -L "$path" ]] || fail "Already exists: $path. Use the update procedure for an existing installation."
done

# 2. Download and check the package and support bundles in a private
# directory. Each archive contains one named top-level directory.
stage='package preparation'
installation_started=no
umask 027
work_dir=$(mktemp -d)
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir -- "$work_dir/code" "$work_dir/support"
download_archive "$distribution/$version.tar.bz2" "$work_dir/code"
source_dir="$work_dir/code/$version"

[[ -d "$source_dir" && ! -L "$source_dir" && -f "$source_dir/index.php" ]] ||
    fail "The package must contain $version/index.php."
shared_files=(disk_quota_allowances.txt js_in_database_authorised.txt heuristConfigIni.php index.html)
for name in "${shared_files[@]}"; do
    [[ -f "$source_dir/movetoparent/$name" ]] || fail "Missing package file: movetoparent/$name"
done
filestore_template="$source_dir/admin/setup/.htaccess_for_filestore"
[[ -s "$filestore_template" ]] || fail "Missing or empty filestore .htaccess template."

for bundle in external_h5 vendor help; do
    download_archive "$distribution/HEURIST_SUPPORT/$bundle.tar.bz2" "$work_dir/support"
    [[ -d "$work_dir/support/$bundle" && ! -L "$work_dir/support/$bundle" ]] ||
        fail "The support archive must contain the $bundle directory."
done

# Fetch the distribution helper into private staging so we can inspect
# the HTTP status before installing it. A missing file (404 or 410)
# permits the package fallback. Network errors, other HTTP errors and
# invalid helper files stop the install before it writes to the web root.
printf 'Checking for the independently maintained permissions helper.\n'
permissions_status=$(curl --show-error --silent --location --proto '=https' --proto-redir '=https' \
    --connect-timeout 20 --retry 2 --output "$work_dir/setPermissions.sh" --write-out '%{http_code}' \
    "$permissions_url") || fail "Could not download $permissions_url."

case "$permissions_status" in
    200)
        printf 'Using the permissions helper from HeuristRef.net DISTRIBUTION.\n'
        [[ ! -L "$source_dir/server_management" ]] || fail "Unexpected server_management symlink in the package."
        mkdir -p -- "$source_dir/server_management"
        cp --remove-destination -T -- "$work_dir/setPermissions.sh" "$source_dir/$permissions_path"
        ;;
    404|410)
        printf 'Distribution helper is absent. Looking for the package helper at %s.\n' "$permissions_path"
        ;;
    *)
        fail "HeuristRef.net returned HTTP $permissions_status for $permissions_url."
        ;;
esac
permissions_file="$source_dir/$permissions_path"
[[ ! -L "${permissions_file%/*}" && -f "$permissions_file" && ! -L "$permissions_file" && -s "$permissions_file" ]] ||
    fail "Missing or empty permissions helper: $permissions_path"
IFS= read -r permissions_header < "$permissions_file" ||
    fail "Cannot read the permissions helper header."
[[ "$permissions_header" == '#!/usr/bin/env bash' || "$permissions_header" == '#!/bin/bash' ]] ||
    fail "The permissions helper must start with a Bash shebang."
bash -n "$permissions_file"

# Some packages already include the support symlinks. Set the expected
# relative targets explicitly. GNU ln -T treats the destination as a link
# name and fails if a real directory already occupies that name.
ln -sfnT -- ../HEURIST_SUPPORT/external_h5 "$source_dir/external"
ln -sfnT -- ../HEURIST_SUPPORT/vendor "$source_dir/vendor"
ln -sfnT -- ../HEURIST_SUPPORT/help "$source_dir/help"

# 3. Create the permanent tree. A plain mkdir reserves the new HEURIST
# directory so a second installer cannot merge into it. Start with a private
# directory and let the permissions helper set the application access.
stage='installation of code and site defaults'
printf 'Installing Heurist in %s\n' "$heurist_dir"
mkdir -m 0700 -- "$heurist_dir"
installation_started=yes
cp -R -- "$source_dir" "$heurist_dir/$version"
cp -R -- "$work_dir/support" "$heurist_dir/HEURIST_SUPPORT"
mkdir -- "$heurist_dir/HEURIST_FILESTORE"
cp -- "$filestore_template" "$heurist_dir/HEURIST_FILESTORE/.htaccess"

# Copy the four shared defaults installed by the original installer.
# Keep the package copies as templates. Other movetoparent files, such as
# the domain router, robots policy and error pages, are site choices.
for name in "${shared_files[@]}"; do
    cp -- "$source_dir/movetoparent/$name" "$heurist_dir/$name"
done

# 4. Set permissions using the maintained helper. It checks that
# HEURIST/heurist resolves, so create the internal alias before running it.
# With the "heurist" package, the application already occupies that path.
# The helper gives the heurist group read access to application files and
# write access to the filestore. Bash also works after the helper removes
# execute bits from files in the application tree.
stage='permission setup'
if [[ "$version" != heurist ]]; then
    ln -sT -- "$version" "$heurist_dir/heurist"
fi
printf 'Applying Heurist permissions.\n'
bash "$heurist_dir/$version/$permissions_path"

# 5. Publish the web-root links after setup succeeds. Never replace a
# destination that appeared since the initial checks. Point the switchboard
# at HEURIST so Apache serves the shared index.html.
stage='publication of web-root links'
if [[ "$version" != heurist ]]; then
    ln -sT -- "HEURIST/$version" "$base_dir/$version"
fi
ln -sT -- HEURIST "$base_dir/heurist_switchboard"
ln -sT -- HEURIST/heurist "$base_dir/heurist"

cat <<MESSAGE

Heurist files installed at $heurist_dir/heurist.

Edit the shared configuration before using the application.
    sudo nano $heurist_dir/heuristConfigIni.php
Set the database connection and local settings as described in that file.

Open https://<server>/heurist/ to start Heurist.
The switchboard is at https://<server>/HEURIST/ or https://<server>/heurist_switchboard/.
Confirm that PHP can write to the filestore and that Apache blocks direct
access to protected filestore contents before opening the site to users.

If the filestore needs more space, it can live on another volume with a
symlink at $heurist_dir/HEURIST_FILESTORE. Keep HEURIST_FILESTORE as
the final component of the real directory path and re-run the permissions
helper after moving it. Apply the server's Apache and SELinux rules to the new location.
MESSAGE
