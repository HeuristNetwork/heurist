# Review of server-management changes, 13 December 2026

The architectural direction is useful: maintained operational code belongs in the application repository, while credentials, configuration, job scheduling and operational data belong to each server. However, the checked-in migration is incomplete. Deploying the current model crontab on a fresh server will not establish working monitoring and backups without corrections.

The range also includes changes to scheduled-report diagnostics, temporary-record filtering, ticket record-type resolution, distribution packaging and shared web-root files. These were inspected alongside the management scripts. No additional confirmed defect is asserted for the application changes on the basis of static inspection alone.

## Findings

### P1 — Plaintext database credentials remain in published source

Locations include `server_management/nightly_scripts/backup_all_dbs.sh:24`, `list_all_dbs.sh:22`, `list_all_fields.sh:19`, `list_all_rectypes.sh:19`, `list_all_users_unique.sh:22`, `list_all_websites.sh:28`, and `server_management/heuristref/BookStack_SQL_and_Files_Daily_Dump.sh:15`.

Commit `943a087cc` says an exposed root password was removed and changed, but a password argument remains in the dump command and several other scripts still embed credentials. Their present validity cannot be established from Git. The distribution builder retains these directories, so they also enter release archives. Do not copy secret values into documentation or issue reports.

Required correction: remove every embedded credential, rotate any that remain valid (including BookStack), and use external configuration, protected client option files or login paths. A later source edit does not remove a secret from existing Git history or published archives.

### P1 — Legacy backup can destroy the last good dump and report success

Location: `server_management/nightly_scripts/backup_all_dbs.sh:17–26`.

The `/bin/sh` script runs `mysqldump | bzip2 > existing-backup` without checking both process statuses. If authentication, connectivity or a dump fails, successful compression of empty/partial input supplies status zero. Redirection has already truncated the previous backup. The subsequent success check therefore reports success. The schema query also lacks `-N`, so its header is treated as a database name. `read -t` is not portable to all `/bin/sh` implementations.

Required correction: retire this script in favour of the consolidated PHP runner, or use checked pipeline statuses, private temporary output and atomic publication only after a successful dump. Test a forced dump failure and confirm that the previous backup survives.

### P1 — The model crontab uses removed paths and schedules overlapping work

Location: `server_management/model_configuration_files/model_crontab_to_run_scripts.txt:22–60,84–136`.

Examples: `heurist/alert_server.sh` moved to `server_management/code_setup_and_monitor/`; the report script moved there too; `server_management/setPermissions.sh` no longer exists; and the nightly PHP script moved into `nightly_scripts/`. The support-sync path is also wrong. Much of the file still invokes `/srv/scripts`. The model additionally schedules `dailyCronJobs.php` twice, and contains both consolidated and legacy backup/archive jobs.

Effect: missing-file failures, silently disabled monitoring where stderr is discarded, and duplicate reminders/reports if both daily entries are installed. Overlapping legacy and PHP archive writers do not share the PHP runner's lock.

Required correction: replace the transitional template with role-specific schedules, explicit interpreters and current paths. Schedule each operation once. A proposed minimal schedule is in the companion operations guide.

### P1 — Distribution builder stops updating the installer/updater download endpoints

Location: `copy_distribution_files.sh:77`.

The builder copies only root-level `./*.sh` to `DISTRIBUTION`. The installer and updater now live in `server_management/code_setup_and_monitor/`. They remain in the application archive but are no longer copied to the standalone locations used by installation instructions and cron. A server with existing distribution files can continue serving stale scripts; a newly built distribution directory can lack them entirely.

Required correction: explicitly publish the relocated installer/updater. Keep the separately maintained distribution permissions helper under its stated maintenance policy, rather than overwriting it accidentally. Validate the standalone files and an extracted release together before publishing.

### P2 — Installer's advertised permissions-helper fallback is broken

Location: `server_management/code_setup_and_monitor/install_heurist.sh:55,169–177`.

`permissions_path=server_management/setPermissions.sh` is the old location. When the independently maintained distribution helper returns 404/410, the package fallback fails despite the helper being shipped at `server_management/code_setup_and_monitor/setPermissions.sh`. Installation succeeds through this stage only when the separate helper is available and valid.

Required correction: use the actual packaged helper path consistently. Test both a successful independent-helper download and the 404/410 fallback.

### P2 — Permissions policy makes direct script execution fail

Locations: `server_management/code_setup_and_monitor/setPermissions.sh:59` and `update_heurist.sh:169`; direct execution examples appear throughout the model crontab.

Application files are set to `0640`, including shell and PHP CLI scripts. Direct cron execution then fails with permission denied even after the paths are fixed. A shebang does not bypass the missing execute bit. Merely running chmod once is temporary because the next permissions reset/update removes it again.

Required correction: invoke `/bin/bash script.sh` and the selected absolute PHP CLI executable in cron and any script-to-script calls, or define and preserve a deliberate executable-file policy. Explicit interpreters fit the current policy.

### P2 — Imported scripts retain dependencies on the separate scripts directory

Locations: `nightly_scripts/run_checks_and_email_lists_to_support.sh:16–29`, `check_for_required_tables.sh:14–17`, and the `list_all_*` scripts.

The report orchestrator still executes `/srv/scripts/list_all_*.sh`; list scripts write into `/srv/scripts/results` (some use uppercase `RESULTS`). The table checker expects `/srv/scripts/required_tables_list_for_checking_script.txt`, whereas the repository file is named `check_for_required_tables_list.txt`. Copying the source into the repository did not remove these dependencies. Operational paths also disagree: legacy backups use `/srv/BACKUP`, while the PHP runner defaults to `/data/BACKUP`.

Required correction: adopt the PHP runner with explicit paths, or resolve sibling files from each shell script's own directory and move writable state to a configured external directory. Existing data directories must be mapped deliberately during migration.

### P2 — Archive cleanup script contains an unmatched `done`

Location: `server_management/nightly_scripts/remove_dupes_from_archive.sh:105`.

`bash -n` fails at the trailing `done` left below a commented-out experimental loop. The script cannot complete successfully. Bash may execute preceding top-level commands before encountering a later syntax error, so this should not be tried against real archives to diagnose it.

Required correction: remove the unfinished experimental fragment or retire the script. Prefer one reviewed retention implementation; the PHP runner rejects combining its monthly and latest-four policies.


## Suggested order of work

1. Remove credentials and confirm rotation; replace the unsafe legacy backup schedule.
2. Correct standalone distribution publication and the installer fallback path.
3. Replace the model cron with current paths and explicit interpreters; remove duplicate jobs.
4. Choose the PHP runner or repair and support the legacy shell route explicitly.
5. Validate on a Linux staging host, including failed dumps, restoration, mail delivery, an update, and the next scheduled run.
6. Confirm the live-server inventory in the companion guide, then publish the adapted guide in Understanding Heurist.
