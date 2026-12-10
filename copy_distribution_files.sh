#!/bin/sh

# Run as sudo

# If you can't run copy_distribution_files.sh eg. file not found, it is probably due to it having acquired Windows line endings
# Run    dos2unix copy_distribution_files.sh   to fix the problem

# copy_distribution_files.sh: Creates a distribution package in heurist-build from a Heurist working directory
# then copies this to the appropriate distribution name in .../HEURIST/DISTRIBUTION
# This file is intended for internal use of the development team on the HeuristRef.net server and should
# normally be deleted from the install package.

# ---------------------

# @package     Heurist academic knowledge management system
# @link        http://HeuristNetwork.org
# @copyright   (C) 2005-2023 University of Sydney, 2024 onwards Ian Johnson / Heurist Network
# @author      Ian Johnson     <ian.johnson.heurist@gmail.com>
# @author      Artem Osmakov   <osmakov@gmail.com>
# @license     http://www.gnu.org/licenses/gpl-3.0.txt GNU License 3.0
# @version     7.0

# Licensed under the GNU License, Version 3.0 (the "License"); you may not use this file except in compliance
# with the License. You may obtain a copy of the License at http://www.gnu.org/licenses/gpl-3.0.txt
# Unless required by applicable law or agreed to in writing, software distributed under the License is
# distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied
# See the License for the specific language governing permissions and limitations under the License.

set -e

version=${1:-}
case "$version" in
    ''|.|..|-*|*[!a-zA-Z0-9._-]*)
        printf '%s\n' \
            'Usage: sudo ./copy_distribution_files.sh h6.x.x [codeonly]' \
            'Use the appropriate version, for example h7-alpha or h7-beta. codeonly is optional.' >&2
        exit 1
        ;;
esac

# copy_distribution_files.sh
# --------------------------
# This file copies all necessary Heurist distribution files and support files from the current directory
# (any Heurist hx-xx program directory) to a temporary directory in the heurist-build directory in /var/www/html/HEURIST.
# Make sure the current directory is the up-to-date version you want to package.
# The script is set up for the HeuristRef.net server and may require modification for other directory layouts

# RUN THIS FILE FROM AN hx-xx DIRECTORY CONTAINING DESIRED HEURIST CODE

# Creates heurist-build directory in /var/www/html/HEURIST and places final result in HEURIST/DISTRIBUTION

heurist_dir=/var/www/html/HEURIST
distribution_dir="$heurist_dir/DISTRIBUTION"
build_dir="$heurist_dir/heurist-build"
stage_dir="$build_dir/$version"
archive_name="$version.tar.bz2"
archive_path="$build_dir/$archive_name"
support_source="$heurist_dir/HEURIST_SUPPORT"
support_destination="$distribution_dir/HEURIST_SUPPORT"

verification_file=admin/verification/verifyInstallation.php
if [ ! -f "$verification_file" ]; then
    printf '%s\n' 'Run this script from the Heurist program directory you want to package.' >&2
    exit 1
fi

printf '\n%s\n\n' 'HEURIST DISTRIBUTION BUILDER'
printf '%s\n\n' "Run from $heurist_dir/hx-xxxxxxx program directory using sudo"

# PRELIMINARIES
# -------------

# Copy the standard install and update scripts to the DISTRIBUTION directory
printf '%s\n' \
    'Copying installer and update shell scripts from the root of the current instance and installers/' \
    'The installer and update scripts are accessed directly to download and install tarballs'
cp -- ./*.sh "$distribution_dir/"

# Update record type icons and icon library from the Heurist_Core_Configuration database.
# This ensures that when new record types are added to the core definitions text file
# (generated from this database), you will have an icon for each record type.

# rectype-icons no logner exist at 10 dec 26
# icon_source="$heurist_dir/HEURIST_FILESTORE/Heurist_Core_Definitions/rectype-icons"
# icon_destination=admin/setup/dbcreate/icons/defRecTypes
# cp -- "$icon_source"/*.* "$icon_destination/icon/"
# cp -- "$icon_source"/thumb/*.* "$icon_destination/thumbnail/"

# BUILD DISTRIBUTION IN heurist-build
# -----------------------------------

# File paths explicitly name heurist-build so cleanup is confined to this directory
# and to the build files identified by the version parameter.

# Clean up the staging directory for this version and recreate it.
rm -rf -- "$stage_dir"
mkdir -p -- "$stage_dir"

printf '\nCopying files to %s\n' "$stage_dir"

# Copy the files in the current codebase to hx.x.x as defined in the parameter.
cp -R -- ./* "$stage_dir/"

# ----------------------------------------------------------------------------
# Remove any superfluous files, only from the distribution staging directory.

# ADD ANY OTHER THINGS WHICH ARE NOT NEEDED IN TEH DISTRIBUTION

# Installer/update scripts have already been copied separately to DISTRIBUTION.
rm -f -- "$stage_dir"/*.sh "$stage_dir"/*.bat

# Docker is a development stack, not needed by the standard PHP distribution.
# Keep generated hclient/bundles, PHP vendor dependencies and Composer manifests.
# Keep documentation/api and documentation/context_help: they are served at runtime.
for item in \
    docker docker-compose.yml Dockerfile .dockerignore \
    node_modules package.json package-lock.json eslint.config.mjs \
    jsdoc.json phpdoc.dist.xml scripts tests \
    server_management/server_synchronisation \
    documentation/development documentation/docker-dev-stack.md \
    documentation/docker-compose-setup.md \
    sync_code_repo.md sync_code_repo_h8-alpha.md \
    .git .github .gitignore .gitattributes .idea .vscode .agents .codex .env
do
    rm -rf -- "$stage_dir/$item"
done

# ------------------------------------------------------------------------------

# Now zip it all up as a tarball for distribution on the Heurist web site.
printf '\nCreating tarball %s\n' "$archive_path"
# Note: c=create j=bzip2 f=file
tar -cjf "$archive_path" -C "$build_dir" "$version/"
rm -rf -- "$stage_dir"

# Show what we have got in the directory.
printf '\nTarball in the heurist-build directory:\n'
ls -lh -- "$archive_path"

# Avoid problems with shell scripts having DOS line endings.
# dos2unix no longer exists on our server @ Feb 2019 and files are OK
# dos2unix install_heurist.sh
# dos2unix update_heurist.sh

# PHP extensions verification function for use prior to installing a new Heurist system
# Allows it to be downloaded on its own without running into the PHP execution barrier
zip -j "$distribution_dir/verifyInstallation.zip" "$verification_file"

# -----------------------------------------------------------------------------------------
# Don't zip support files if codeonly is set (same parameter as for heurist_update script)
if [ "${2:-}" != codeonly ] && [ "${3:-}" != codeonly ]; then
    printf '\nCreating support library tarballs in %s for external_h5, vendor and help\n' \
        "$support_destination"

    # GOTCHA: If the support directory is not set up, tar cannot write into it.
    mkdir -p -- "$support_destination"

    for library in external_h5 vendor help; do
        tar -cjf "$support_destination/$library.tar.bz2" -C "$support_source" "$library/"
    done
fi
# ------------------------------------------------------------------------------------------

cp -- "$archive_path" "$distribution_dir/"

chown -R root:heurist "$distribution_dir"
chmod -R g+rx-w "$distribution_dir"

# Cleanup
rm -f -- "$archive_path"

printf '\nDistribution %s copied to %s.\n\n' "$archive_name" "$distribution_dir"
printf '%s\n' \
    'DO NOT CHANGE THE NAME of the tar.bz2 file. It extracts to a folder of this name.' \
    'The installation uses the filename parameter to find this folder.'
printf '\n'
