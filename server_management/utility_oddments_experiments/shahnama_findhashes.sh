#!/usr/bin/env bash
# /srv/scripts/findhashes.sh
# Reads unidentified_hashes.csv (tab-delimited: record_id<TAB>hash)
# and searches /data/Shahnama for files whose names contain the hash.
# Outputs hash_results.csv with: record_id<TAB>hash<TAB>matching_files
# (pipe-separated if multiple).

set -Eeuo pipefail

script_dir="$(cd "$(dirname "$0")" && pwd)"
input_file="$script_dir/unidentified_hashes.csv"
output_file="$script_dir/hash_results.csv"
# search_dir="/data/New_Shahnama_images"
# search_dir="/var/www/html/HEURIST/HEURIST_FILESTORE/New_Shahnama_Project/PaintingJPGs"
search_dir="/data/TRANSFER/apps/shahnamatc"

# start fresh
echo -e "record_id\thash\tmatching_files" > "$output_file"

while IFS=$'\t' read -r rec_id hash; do
    # skip empty lines or header
    [[ -z "$rec_id" || "$rec_id" == "record_id" ]] && continue

    # find matching files (recursively) and join with |
    matches=$(find "$search_dir" -type f -name "*$hash*" -print 2>/dev/null \
              | tr '\n' '|' | sed 's/|$//')
 if [[ -z "$matches" ]]; then
        matches="not found"
    fi
    echo -e "$rec_id\t$hash\t$matches" >> "$output_file"
done < "$input_file"

