# Directory: export/xml

## Overview
This directory contains scripts for exporting Heurist database content and structures in XML-based formats, specifically HML (Heurist Markup Language) and KML (Keyhole Markup Language).

## Key files
*   `flathml.php`: Exports Heurist records to a "flattened" HML (XML) format, where records are referenced rather than redundantly generated. Supports command-line execution, various output options (stubs, reverse pointers), and a special multi-file mode for HuNI.
*   `kml.php`: Exports Heurist record data to KML format. It can output existing KML files linked to records or generate KML placemarks from WKT geometry data within records. It also supports KML NetworkLinks.

## Request limiting
3 Dec 2026: Large numbers of requests for single record HML files with 1 level (ie. including connections) caused the server to lock up due to exhaustion of the shared pool. flathml.php was modified to limit to (by default) 30 requests/minute for one database and 100 requests per minute for all databes together. The requests are recorded in txt files in .../HEURIST_FILESTORE/_EXPORT_RATE_COUNTER.d

The .txt fileS track one database. The long filename is the SHA-256 hash of the database name returned by $system->dbname(). Each line is a Unix timestamp, with fractional seconds, for an export request that passed the limiter. Your example shows three admissions over about 28 seconds. An admission is recorded before the export runs, so it counts even if the export later fails.

When a new request arrives for that database, the older code opens its counter, discards timestamps more than 60 seconds old, and counts the remainder. If there are already 30, it returns HTTP 429. Otherwise it records the new timestamp and proceeds. The file is pruned when a request updates it, so it can still show old timestamps long after traffic has stopped.

The overall limit uses a different file. It uses a shared requests.json in the same directory. Each entry contains both a timestamp and a database hash. The code counts all entries in the last 60 seconds for the overall limit of 100, and only entries matching the current database hash for that database’s limit of 30. A single requests.lock protects the count-and-update step across PHP workers. If the lock is busy, the revised code returns HTTP 503 promptly. If a rate limit is reached, it returns HTTP 429.

TODO: 
* Use database names rather than hashes - they are unique, hashing appears unnecessary
* Remove any txt files older than 2 minutes whenever an update is directed to the directory, 
we are only interested in calls within a 1 minute period
* Make sure the dirctory and the json file are created if missing
