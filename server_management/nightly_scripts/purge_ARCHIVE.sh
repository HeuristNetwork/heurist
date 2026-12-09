#!/bin/bash

# This script purges the backups archive directory leaving only the latest backup file for each database for each month
# It can be run daily and will delete the previous backup file until it gets to the next month
# Expect roughly a 5x reduction in volume on an unpurged archive directory

# Directory containing the backup files
BACKUP_DIR="/data/BACKUP/ARCHIVE" # Update this to the actual path

# Change to the backup directory
cd "$BACKUP_DIR" || { echo "Error: Unable to access directory $BACKUP_DIR"; exit 1; }

# Find all unique database names (prefixes)
DB_NAMES=$(ls hdb_*.sql.bz2.* 2>/dev/null | sed -E 's/\.sql\.bz2\.[0-9]{4}-[0-9]{2}-[0-9]{2}$//' | sort -u)

# If no files are found, exit
if [ -z "$DB_NAMES" ]; then
    echo "No database backup files found in $BACKUP_DIR"
    exit 0
fi

echo "Processing backup files in $BACKUP_DIR..."

# Loop through each database name
for DB_NAME in $DB_NAMES; do
    echo "Processing database: $DB_NAME"

    # Get all files for this database
    DB_FILES=$(ls ${DB_NAME}.sql.bz2.* 2>/dev/null)

    # If no files found for this database, skip it
    if [ -z "$DB_FILES" ]; then
        echo "No files found for database: $DB_NAME"
        continue
    fi

    # Create a temporary list to store the files to keep
    FILES_TO_KEEP=()

    # Group files by month
    MONTHS=$(echo "$DB_FILES" | sed -E 's/^.*\.sql\.bz2\.([0-9]{4}-[0-9]{2})-[0-9]{2}$/\1/' | sort -u)

    for MONTH in $MONTHS; do
        # Find the latest file for the current month
        LATEST_FILE=$(echo "$DB_FILES" | grep "\.sql\.bz2\.${MONTH}-" | sort -t. -k4 -r | head -n 1)
        FILES_TO_KEEP+=("$LATEST_FILE")
    echo Keeping $LATEST_FILE
    done

    # Delete all other files except the ones in the keep list
    for FILE in $DB_FILES; do
        if [[ ! " ${FILES_TO_KEEP[@]} " =~ " $FILE " ]]; then
        
    # Check if the file is at least 10 days old 
                if [[ $(find "$FILE" -mtime +10 2>/dev/null) ]]; then 
                    echo "Deleting: $FILE"
                    rm -f "$FILE" 
                fi
        fi
    done
done

echo "Cleanup completed for all databases."

