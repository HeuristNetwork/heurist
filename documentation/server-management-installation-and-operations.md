# Running server administration from the Heurist codebase

Draft for Understanding Heurist, based on repository state reviewed on 13 December 2026. Read the accompanying [code review](server-management-review-2026-12-13.md) before deploying: the repository's existing cron model and some legacy scripts need correction. The commands below are proposed configuration examples, not a record of changes made on either production server.

## What changed

Server-management source is now stored with the application under `server_management`. A normal code update can deliver changes to these scripts; administrators no longer need a separately maintained copy of their source under `/srv/scripts`.

The codebase does not replace server configuration. Each installation still needs operating-system packages, service configuration, credentials, writable backup/report directories and scheduled jobs. Keep these outside the version directory so that replacing application code does not remove them.

| Repository location | Purpose |
| --- | --- |
| `server_management/code_setup_and_monitor/` | Installer, updater, permission reset, alert monitor and configuration report |
| `server_management/nightly_scripts/nightly_procedures.php` | Consolidated PHP backup, archive, inventory and reporting runner |
| `server_management/nightly_scripts/*.sh` | Legacy individual jobs; several still require migration before standalone use |
| `server_management/heuristref/` | Reference-server BookStack, membership, build and development jobs |
| `server_management/model_configuration_files/` | Configuration examples; the current cron example is transitional |
| `server_management/server_synchronisation/` | Optional synchronization tools; excluded from current standard release archives |
| `server_management/utility_oddments_experiments/` | Experiments and historical utilities, not a production installation procedure |

## What must be installed or configured

These requirements are derived from the scripts. They do not prove which packages Ian installed on HeuristRef or Huma-Num.

| Component | Requirement and purpose |
| --- | --- |
| Linux environment | Bash, GNU core utilities, find, grep, awk, sed, sort, diff, tar, bzip2 and standard process tools. The scripts use Linux `/proc`; monitoring and service reports expect systemd. |
| Heurist web/database services | A working release-compatible Apache/PHP/database installation and the shared support bundles. Installing management scripts does not install these services. |
| PHP CLI for consolidated runner | PHP **8.4 or later**, PDO MySQL and ZipArchive; enable `proc_open` and required process functions in CLI configuration. PHP cURL is additionally needed for BookStack production. CLI and web PHP can load different configurations. |
| Database client | A compatible `mysqldump` with the exact options used by the PHP runner; verify MySQL-client compatibility before using a MariaDB client. The legacy shell jobs and configuration report also call `mysql`. |
| Low-priority execution/locks | `nice` and `ionice` for child jobs; `flock` for the shell monitor and configuration sampler (normally supplied with util-linux). PHP uses its own `flock` function. |
| HTTPS | Command-line curl, trusted CA certificates, DNS and outbound HTTPS for updates and the shell monitor's public-page checks. |
| Mail | A configured local mail submission/relay service. The PHP runner calls PHP `mail()`; the shell monitor calls the `mail` executable. Installing one does not verify the other. |
| Scheduler | cron/crond or an equivalent scheduler; install explicit jobs after configuration and manual verification. |
| PHP-FPM status monitoring | `cgi-fcgi`, a readable dedicated local status socket, and `pm.status_path` / `pm.status_listen` in the Heurist FPM pool. Needed for the shell alert monitor. |
| Optional remote copies | rsync and an OpenSSH client, a remote account, authorized key, verified host key and destination permissions. |
| Optional reference-server builds | Git, Node.js/npm and rsync for the checked-in build scripts; use each project's package lock and engine requirements. Ordinary PHP-server deployments do not need a JavaScript build toolchain solely to run nightly jobs. |
| Optional BookStack exports | Existing BookStack application/database, API token with export access, PHP cURL for the consolidated producer, and SSH/rsync or Git credentials for the selected publication destinations. Legacy BookStack shell exporters additionally use tools such as jq and unzip. |

Use the server distribution's package manager to provide these commands and extensions. The archived `prerequisites_old` installers are historical references. The current prerequisite checker is supplementary: its PHP 8.0 acceptance is insufficient for the consolidated maintenance runner, and it does not establish mail delivery or FPM monitoring.

## Layout, access and external state

The installer and permissions helper currently assume `/var/www/html/HEURIST`. A typical layout is:

```text
/var/www/html/HEURIST/
    heurist/                 stable application path (directory or version alias)
    h7-alpha/                optional version directories
    HEURIST_SUPPORT/         external, vendor and help bundles
    HEURIST_FILESTORE/       directory or link to persistent storage
    heuristConfigIni.php     shared private server configuration
/data/BACKUP/                SQL dumps and ARCHIVE/ (configurable)
/data/MONITORING/            maintenance reports, locks and RESULTS/ (configurable)
/var/lib/heurist-server-monitor/  shell monitor reminder state
```

Create the `heurist` group and add the actual Apache/PHP-FPM service accounts and trusted administrators. Restart affected services so workers acquire supplementary groups. The permissions helper applies `root:heurist`, application directories `2750` / files `0640`, and filestore directories `2770` / files `0660`. It skips the remote-backup subtree when scanning the filestore. Ensure the filestore's resolved path ends in `HEURIST_FILESTORE`, as the helper checks this.

Configure Apache to follow the intended aliases, honour the application's access rules and prevent public access to backups, private configuration, reports and operational source files. Configure SELinux file contexts and service access where enforcing. The report sampler writes private reports in `/var/www/html/HEURIST` when that directory exists; arrange HTTP access rules as well as filesystem permissions.

Keep backup/report directories private and outside replaceable code, with adequate space for dumps, archive history and temporary output. The PHP runner creates directories with private modes and uses umask `0077`. The legacy shell scripts use different paths and permissions; do not assume they are interchangeable.

## Configure the consolidated maintenance runner

Add server-specific settings to the shared `heuristConfigIni.php`. It already supplies the database host, port, administrative username/password, server name and filestore path. Protect that file and never commit real passwords or tokens.

```php
$sysAdminEmail = ['admin@example.org'];
$monitoringEmailFrom = 'heurist@example.org';
$monitoringHeuristCodeDir = '/var/www/html/HEURIST/heurist';
$monitoringBackupDir = '/data/BACKUP';
$monitoringDir = '/data/MONITORING';
$monitoringDiskPath = '/data';
// Optional separate dump credentials, owned by the account running cron:
$monitoringMysqlLoginPath = 'heurist-maintenance';
```

If the login-path setting is omitted, the runner creates a private temporary MySQL option file from the shared database settings and deletes it afterwards. A login path affects the dump client; PDO still uses the configured database account. Provision both with the permissions needed to enumerate and read the intended `hdb_` schemas and dump their tables, routines, triggers and events. Confirm the exact privileges against the chosen MySQL version by performing and restoring a test dump.

Existing servers may use `/srv/BACKUP`. Set `$monitoringBackupDir` to that existing location, or migrate the data deliberately before changing it. The default `/data/BACKUP` does not automatically discover old archives. Likewise, set the monitoring and filestore paths explicitly rather than relying on matching directory names.

The runner currently sets its own timezone to `Europe/Paris`; cron runs in the scheduler's configured timezone. Check both when choosing backup and transfer times.

| Profile | Work performed |
| --- | --- |
| `STANDARD` | SQL dumps, archive changed dumps, monthly archive retention, required-table checks and database/type/field/user/website inventories |
| `WEEKLY` | Filestore disk-usage inventory |
| `MONTHLY` | Scan the filestore for old alpha-version links |
| `BOOKSTACK` | Produce and verify BookStack backups; publish to configured destinations |
| `BOOKSTACK_CHECK` | Check received BookStack backups; no producer configuration required |
| `MEMBERSHIP` | Refresh association membership and update ticket membership status |
| `PACKAGES` | Build full archive packages for explicitly configured databases |
| `SERVERS` | Write the configured server-URL inventory |
| `ALERTSERVER` | Load/disk alerts only; does not include FPM or website checks |
| `ARCHIVE_LATEST4` | Alternative archive-retention policy; cannot be combined with `STANDARD` |

`STANDARD` is the default when no profile is supplied. It includes deletion of old dated SQL archives under its retention policy: recent dated dumps are kept, together with the latest older dated copy per month. Review this before the first real run. `--dry-run` prints job names only; it does not test credentials, dependencies, storage or deletion candidates.

The runner writes consolidated ODT reports under the monitoring directory and TSV/text working results under `RESULTS/`. It retains recent reports and an older report per month. It mails a text report with failure/warning counts; the ODT path appears in that report. A failure returns a nonzero exit status. Maintenance invocations use a nonblocking lock: an overlapping invocation can be skipped, so space out profiles and inspect scheduler output.

## Configure the five-minute shell monitor

Run the shell monitor for PHP-FPM capacity and public-site checks as well as load/disk alerts. It has separate configuration from the PHP runner. Set its environment variables in cron, including the public URL and actual data filesystem. Its current recipient list is hard-coded near the start of `alert_server.sh`; `$sysAdminEmail` and cron `MAILTO` do not override it. Make that configurable before deploying to other installations.

For a PHP-FPM pool such as `[www]`, configure a dedicated local status listener; example values are:

```ini
pm.status_path = /fpm-status
pm.status_listen = /run/php-fpm/www-status.sock
```

Use paths and pool/service names appropriate to the host. Validate the FPM configuration and reload the service, then confirm that the socket exists and root can read it with `cgi-fcgi`. Keep the status listener local. The script can discover running pools; set `FPM_SERVICE`, `FPM_POOL` and status parameters explicitly if discovery is ambiguous.

```sh
/bin/bash /var/www/html/HEURIST/heurist/server_management/code_setup_and_monitor/alert_server.sh --check-setup
/bin/bash /var/www/html/HEURIST/heurist/server_management/code_setup_and_monitor/alert_server.sh --test-mail
```

Set `HEURIST_URL` for these checks if the public name cannot be inferred. Check actual receipt of the test message: a successful local submission does not prove delivery.

## Proposed minimal root crontab

Replace `/usr/bin/php` with the CLI binary verified for this server. These examples assume a stable `heurist` path and one-tier database access. They use explicit interpreters because the permissions policy removes executable bits. Keep cron error delivery enabled during commissioning.

```cron
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
MAILTO=admin@example.org
HEURIST_URL=https://heurist.example.org/heurist/
DISK_PATH=/data

*/5 * * * * /bin/bash /var/www/html/HEURIST/heurist/server_management/code_setup_and_monitor/alert_server.sh
0 1 * * * /usr/bin/php /var/www/html/HEURIST/heurist/server_management/nightly_scripts/nightly_procedures.php --runList=STANDARD
0 4 * * * /usr/bin/php /var/www/html/HEURIST/heurist/admin/setup/dboperations/dailyCronJobs.php
0 6 * * 0 /usr/bin/php /var/www/html/HEURIST/heurist/server_management/nightly_scripts/nightly_procedures.php --runList=WEEKLY
```

The ordinary daily reminder and scheduled-report job remains separate: it is not included in the PHP maintenance runner's `STANDARD` profile. Add reviewed application cleanup and other jobs separately if needed; the example is not an exhaustive site policy.

The configuration sampler and full permission reset are optional site decisions. Correct invocations are:

```sh
/bin/bash /var/www/html/HEURIST/heurist/server_management/code_setup_and_monitor/server-config-report.sh 0
/bin/bash /var/www/html/HEURIST/heurist/server_management/code_setup_and_monitor/setPermissions.sh
```

The sampler is designed primarily for the RHEL/CentOS/Rocky layout, including `httpd` and `/etc/httpd`. Adapt it for a different distribution. It appends samples to a report; arrange rotation and disk-space monitoring before long-term five-minute scheduling. The permission reset can scan a large tree; choose a time after the longest maintenance window.

On a two-tier installation, choose explicitly where database dumps, web/application jobs and filestore jobs run. Ensure that the chosen runner host has the code, shared configuration, database access and relevant storage. Do not copy the full crontab to both tiers and run every job twice.

## HeuristRef-only and remote-backup setup

Ordinary satellite servers do not need to install BookStack, membership-refresh credentials or a frontend build toolchain merely to obtain server monitoring.

For the consolidated BookStack producer on HeuristRef, configure `$monitoringBookStack` with the application directory, database, protected MySQL login path, API URL/token, backup directory and optional remote/Git destinations. If Git publication is enabled, provision a dedicated staging checkout, Git identity and authentication. SSH publication needs a dedicated key, destination account, host-key verification and write permissions. A code update cannot create this trust relationship.

The legacy BookStack shell scripts instead read `/etc/bookstack-api-token` and use `/srv/BACKUP/BookStack`; they also contain server-specific settings, including an embedded database credential which must be removed. Choose one orchestration route. Do not schedule both legacy exporters/publishers and the PHP `BOOKSTACK` profile for the same destination.

Schedule the receiver's `BOOKSTACK_CHECK` after the expected transfer and configure `$monitoringBookStackDir` to the actual received tree. Combine compatible profiles in one invocation where useful, for example `STANDARD,BOOKSTACK_CHECK` on a receiver or `BOOKSTACK,STANDARD,MEMBERSHIP` on the reference server. `--list` shows the registered order; comma order does not control execution order.

For membership jobs, confirm the scripts, source databases, permissions and output path referenced by the runner's settings. Keep membership authentication outside repository source. For release builds, verify publication of the moved installer/updater before using their standalone download URLs: the current distribution builder needs correction.

## Commissioning and migration

1. Inventory the existing root/user crontabs and timers, `/srv/scripts` customizations, data locations, service accounts, PHP binaries, database clients and mail transport. Preserve a copy of the old configuration for rollback.
2. Resolve the review's credentials, distribution, path and permission issues. Confirm the installed release contains the expected management scripts.
3. Configure external state and secrets. Verify both CLI and service-account access and the exact database dump-client options.
4. Inspect the job selection without executing maintenance:

   ```sh
   /usr/bin/php /var/www/html/HEURIST/heurist/server_management/nightly_scripts/nightly_procedures.php --list
   /usr/bin/php /var/www/html/HEURIST/heurist/server_management/nightly_scripts/nightly_procedures.php --runList=STANDARD --dry-run
   ```

5. Use the runner's `--test-mail` mode after configuration; it creates a test report and submits mail. Confirm receipt. Verify the shell monitor separately using its checks above.
6. On staging, run a real backup, force a dump failure and confirm the last good dump survives, then restore a sample database into an isolated test schema. Confirm filestore recovery through the separate filesystem-backup process. Review archive retention before the first `STANDARD` run on existing history.
7. Disable replaced legacy cron entries at cutover, then enable the new schedule once. Keep application reminder/report jobs separately. Inspect the next actual scheduled execution, reports, timestamps and mail before removing old script copies.
8. Recheck one scheduled cycle after a code update. Verify that stable paths still resolve and that no undocumented local source modifications were lost.

## Information still needed from the live servers

To answer precisely “what had to be installed on HeuristRef”, the server administrator should supply the following inventory, with secret values redacted:

- OS and package versions; package-manager transaction history for the migration period, where retained.
- Active cron entries/timers and their execution accounts; CLI PHP path/version/extensions and `mysqldump` identity/version.
- Mail transport and relay configuration, plus confirmed delivery tests for PHP `mail()` and shell `mail`.
- Actual Apache/FPM service accounts, `heurist` group membership, FPM pool/status-socket configuration, and relevant SELinux policy/context adjustments.
- Backup, monitoring and filestore paths/mounts, ownership and available storage; existing retention policies and restore-test results.
- Names/locations of MySQL login paths, API token files, SSH keys and remote destinations, without passwords, tokens or private-key contents.
- Distribution publication procedure, independent permissions-helper maintenance, Git staging checkout and build-tool requirements actually in use.
- Remaining local modifications or dependencies under `/srv/scripts` and an explanation of how each was migrated or retired.

This inventory establishes what was actually installed. The repository alone establishes what the scripts require, not the history or current configuration of either live server.
