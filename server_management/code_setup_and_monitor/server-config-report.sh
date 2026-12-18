#!/usr/bin/env bash
# Heurist Network — read-only server diagnostics (GPL-3.0).
# Extends the h7dev configuration/memory baseline collector for RHEL-family
# servers, including native and Remi PHP-FPM, MySQL 5.7/8.0/8.4.
# No service restarts, database writes, permission repairs or network uploads.
# Only report storage is modified. Reports may contain sensitive log content.

usage() {
    cat <<'USAGE'
Usage: sudo bash server-config-report.sh INTERVAL [new]
  0 new   Write a complete independent report and exit (nightly/on demand).
  0       Append a difference against the latest report's initial baseline.
  5 new   Start a fresh baseline and sample every five minutes; Ctrl+C stops.
Reports: /var/log/heurist/server-reports/ (root-only, 30-day retention).
Uses root's MySQL login path heurist-root. Missing probes are reported.
USAGE
}
if (( $# == 0 )) || [[ $1 == --help || $1 == -h ]]; then usage; exit 0; fi
if [[ ! $1 =~ ^[0-9]{1,9}$ ]]; then usage >&2; exit 2; fi
interval=$((10#$1 * 60)); shift
start_new=false
if [[ ${1:-} == new ]]; then start_new=true; shift; fi
if (( $# )); then usage >&2; exit 2; fi
if (( EUID != 0 )); then echo 'Run this script with sudo bash or from root cron.' >&2; exit 1; fi
export LC_ALL=C PATH=/usr/sbin:/usr/bin:/sbin:/bin
umask 077
shopt -s nullglob
# Avoid following symlinks or using a web-writable report directory.
report_dir=/var/log/heurist/server-reports
for dir in /var/log/heurist "$report_dir"; do
    if [[ -L $dir || ( -e $dir && ( ! -d $dir || ! -O $dir ) ) ]]; then
        echo "Unsafe report directory: $dir" >&2; exit 1
    fi
    if [[ ! -d $dir ]]; then mkdir -m 0700 -- "$dir" || exit 1; fi
    if [[ $(stat -c %a "$dir") != 700 ]]; then
        echo "Report directory must be mode 0700: $dir" >&2; exit 1
    fi
done
work_dir=$(mktemp -d "$report_dir/.work.XXXXXXXX") || exit 1
trap 'rm -rf -- "$work_dir"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP
script_path=$(realpath -- "${BASH_SOURCE[0]}") || exit 1
app_root=$(dirname "$(dirname "$(dirname "$script_path")")")
base=$(dirname "$app_root")
server_name=$(hostname -f 2>/dev/null || hostname)
mysql_client=(mysql --login-path=heurist-root --protocol=SOCKET --user=root --connect-timeout=5 --batch --force)

section() { printf '\n========== %s ==========\n' "$1"; }
# Bound individual probes; missing optional packages are not fatal. Never log
# command arguments containing credentials (none of these probes use them).
probe() {
    printf '\n$'; printf ' %q' "$@"; printf '\n'
    timeout -k 2 15 "$@"; local rc=$?
    (( rc == 0 )) || printf '[Probe failed/unavailable/timed out: exit %s]\n' "$rc"
}
# Run queries on the configured local server; do not dump SQL statement text,
# credentials, table contents or full InnoDB status (which may contain SQL).
mysql_probe() { timeout -k 2 25 "${mysql_client[@]}" || echo '[MySQL probe failed or timed out]'; }

collect_report() {
    local unit group cgroup metric path fpm config version_dir setting log sock status n
    local -a units=(system.slice httpd.service mysqld.service) logs=() configs=() sockets=()
    section 'Server identification, uptime and clock'
    probe cat /etc/os-release
    probe uname -r
    probe uptime
    probe nproc
    probe systemd-detect-virt
    probe timedatectl
    printf 'Application directory: %s\n' "$app_root"

    # Capture transient activity early, before the slower log/configuration checks.
    section 'CPU, memory, swap, blocked processes and pressure'
    probe free -h
    probe cat /proc/meminfo
    probe swapon --show --bytes
    for setting in cpu io memory; do
        [[ ! -r /proc/pressure/$setting ]] || probe cat "/proc/pressure/$setting"
    done
    ps -eo pid,ppid,user,comm,state,wchan:24,pcpu,rss,vsz,pmem,nlwp --sort=-pcpu | head -n 41
    printf '\nLargest resident memory users (RSS in KiB):\n'
    ps -eo pid,ppid,user,comm,rss,vsz,pmem,nlwp --sort=-rss | head -n 41
    printf '\nProcesses in uninterruptible sleep (D state):\n'
    ps -eo pid,ppid,user,comm,state,wchan:32 | awk 'NR==1 || $5=="D"' | head -n 60

    section 'Live Apache activity (local status endpoint only)'
    # mod_status must already be configured; do not enable or expose it here.
    if command -v curl >/dev/null; then
        status=$(curl --noproxy '*' -fsS --max-time 5 http://127.0.0.1/server-status?auto 2>/dev/null)
        if [[ $status == *BusyWorkers:* || $status == *BusyServers:* ]]; then
            printf '%s\n' "$status" | grep -E '^(Total Accesses|Total kBytes|CPULoad|Uptime|ReqPerSec|BytesPerSec|BytesPerReq|DurationPerReq|BusyWorkers|IdleWorkers|BusyServers|IdleServers|ConnsTotal|ConnsAsync|Scoreboard|ServerUptimeSeconds):'
        else echo '[Local Apache status unavailable; check existing mod_status configuration]'; fi
    else echo '[curl unavailable]'; fi
    section 'Live PHP-FPM activity'
    # Dedicated pm.status_listen sockets remain useful when all workers are busy.
    # Read only status-path and status-listen settings, not environment values.
    configs=(/etc/php-fpm.conf /etc/php-fpm.d/*.conf /etc/opt/remi/php*/php-fpm.conf /etc/opt/remi/php*/php-fpm.d/*.conf)
    for config in "${configs[@]}"; do
        [[ -f $config ]] || continue
        awk -F= '/^[[:space:]]*pm\.status_(path|listen)[[:space:]]*=/ {print FILENAME ":" FNR ": " $0}' "$config"
    done
    # Discover configured dedicated UNIX sockets and standard native/Remi paths.
    while IFS= read -r sock; do [[ $sock == /* && -S $sock ]] && sockets+=("$sock"); done < <(
        for config in "${configs[@]}"; do
            [[ -f $config ]] && awk -F= '/^[[:space:]]*pm\.status_listen[[:space:]]*=/ {v=$2; sub(/;.*/,"",v); gsub(/^[ \t]+|[ \t]+$/,"",v); print v}' "$config"
        done)
    sockets+=(/run/php-fpm/*status*.sock /var/opt/remi/php*/run/php-fpm/*status*.sock /run/php*/*status*.sock)
    if command -v cgi-fcgi >/dev/null; then
        declare -A seen=()
        for sock in "${sockets[@]}"; do
            [[ -S $sock ]] || continue
            path=$(realpath "$sock") || continue
            [[ ${seen[$path]:-} ]] && continue
            seen[$path]=1
            # Heurist servers use /fpm-status. Other paths are shown above;
            # only the dedicated socket is queried, never the main worker socket.
            probe env SCRIPT_NAME=/fpm-status SCRIPT_FILENAME=/fpm-status REQUEST_METHOD=GET cgi-fcgi -bind -connect "$sock"
        done
        (( ${#seen[@]} )) || echo '[No dedicated status socket found]'
    else echo '[cgi-fcgi unavailable; install the fcgi package if needed]'; fi

    section 'MySQL current connections, transactions and lock waits (no SQL text)'
    mysql_probe <<'SQL'
SELECT VERSION() AS mysql_version, @@version_comment AS distribution;
SELECT DB, COMMAND, STATE, COUNT(*) AS sessions, MAX(TIME) AS max_seconds FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() GROUP BY DB, COMMAND, STATE ORDER BY max_seconds DESC LIMIT 50;
SELECT trx_id,trx_state,trx_started,trx_wait_started,trx_mysql_thread_id,trx_rows_locked,trx_rows_modified FROM information_schema.INNODB_TRX LIMIT 50;
SELECT 'Lock wait relationships (version-dependent)' AS diagnostic;
SET @q = IF(VERSION() LIKE '5.7.%', 'SELECT requesting_trx_id,blocking_trx_id FROM information_schema.INNODB_LOCK_WAITS LIMIT 50', 'SELECT REQUESTING_ENGINE_TRANSACTION_ID,BLOCKING_ENGINE_TRANSACTION_ID FROM performance_schema.data_lock_waits LIMIT 50');
PREPARE report_stmt FROM @q;
EXECUTE report_stmt;
DEALLOCATE PREPARE report_stmt;
SQL
    section 'Disk capacity, inodes and short resource samples'
    probe df -hT
    probe df -i
    probe lsblk -o NAME,SIZE,TYPE,MOUNTPOINT
    probe vmstat 1 6
    if command -v iostat >/dev/null; then probe iostat -xz 1 3; else echo '[Optional sysstat/iostat not installed]'; fi
    section 'Network connections and interface counters'
    probe ss -s
    ss -nt state established '( sport = :http or sport = :https )' | awk 'NR>1 {n++} END {print "Established HTTP(S) connections:",n+0}'
    probe ip -s link
    if command -v lslocks >/dev/null; then probe lslocks -o COMMAND,PID,TYPE,MODE,PATH; fi

    section 'Kernel memory settings and huge pages'
    probe sysctl vm.swappiness vm.overcommit_memory vm.overcommit_ratio vm.overcommit_kbytes vm.min_free_kbytes vm.dirty_ratio vm.dirty_background_ratio vm.dirty_bytes vm.dirty_background_bytes vm.max_map_count
    for setting in enabled defrag; do
        path=/sys/kernel/mm/transparent_hugepage/$setting
        [[ ! -r $path ]] || probe cat "$path"
    done
    section 'Service health, memory limits, start times and restarts'
    while read -r unit _; do [[ $unit == *php*fpm.service ]] && units+=("$unit"); done < <(systemctl list-units --all --type=service --no-legend --no-pager '*php*fpm.service')
    for unit in "${units[@]}"; do
        probe systemctl show "$unit" -p Id -p ActiveState -p SubState -p Result -p ActiveEnterTimestamp -p ExecMainStartTimestamp -p MainPID -p ControlGroup -p MemoryAccounting -p MemoryCurrent -p MemoryPeak -p MemorySwapCurrent -p MemorySwapMax -p MemoryHigh -p MemoryMax -p EffectiveMemoryMax -p TasksCurrent -p TasksMax -p NRestarts -p LimitNOFILE
        group=$(systemctl show "$unit" -p ControlGroup --value 2>/dev/null)
        [[ $group == /* && $group != / ]] || continue
        # cgroup v2 on Rocky; v1 on older CentOS installations.
        cgroup=/sys/fs/cgroup$group
        if [[ -r $cgroup/memory.stat ]]; then
            for metric in memory.stat memory.events memory.pressure; do [[ ! -r $cgroup/$metric ]] || probe cat "$cgroup/$metric"; done
        else
            cgroup=/sys/fs/cgroup/memory$group
            for metric in memory.usage_in_bytes memory.max_usage_in_bytes memory.limit_in_bytes memory.failcnt memory.oom_control memory.stat; do [[ ! -r $cgroup/$metric ]] || probe cat "$cgroup/$metric"; done
        fi
    done

    section 'Apache version, MPM and concurrency settings'
    probe httpd -v
    timeout 15 httpd -M 2>&1 | grep -E 'mpm_.*_module|proxy_fcgi_module|status_module|http2_module|error|AH[0-9]+'
    probe httpd -t -D DUMP_RUN_CFG
    probe httpd -S
    # Whitelist operational directives rather than exposing the entire config.
    for config in /etc/httpd/conf/httpd.conf /etc/httpd/conf.modules.d/*.conf /etc/httpd/conf.d/*.conf; do
        [[ -f $config ]] || continue
        awk 'tolower($1) ~ /^(startservers|serverlimit|threadlimit|threadsperchild|maxrequestworkers|maxclients|maxconnectionsperchild|maxrequestsperchild|minspareservers|maxspareservers|minsparethreads|maxsparethreads|keepalive|keepalivetimeout|maxkeepaliverequests|timeout|proxytimeout|h2maxworkers|h2minworkers|errorlog|customlog)$/ {print FILENAME ":" FNR ": " $0}' "$config"
    done
    section 'PHP-FPM effective settings and PHP configuration'
    for fpm in /usr/sbin/php-fpm /opt/remi/php*/root/usr/sbin/php-fpm; do
        [[ -x $fpm ]] || continue
        config=/etc/php-fpm.conf
        if [[ $fpm == /opt/remi/* ]]; then version_dir=${fpm#/opt/remi/}; config=/etc/opt/remi/${version_dir%%/*}/php-fpm.conf; fi
        printf '\n--- %s (%s) ---\n' "$fpm" "$config"
        probe "$fpm" -v
        timeout 15 "$fpm" -tt -y "$config" 2>&1 | awk '/ERROR|WARNING|test is successful/ {print;next} /NOTICE:/ && /\[[^]]+\][[:space:]]*$/ {print;next} /NOTICE:/ && /[[:space:]](user|group|listen|listen\.[[:alpha:]_]+|process\.max|pm(\.[[:alpha:]_]+)?|request_terminate_timeout|request_slowlog_timeout|slowlog|error_log|rlimit_files)[[:space:]]*=/ {print;next} /NOTICE:/ && /php_(admin_)?(value|flag)\[(memory_limit|max_execution_time|max_input_time|max_input_vars|upload_max_filesize|post_max_size|opcache\.[[:alpha:]_]+|realpath_cache_size)\][[:space:]]*=/ {print}'
        timeout 15 "$fpm" -i 2>&1 | awk '/^(Loaded Configuration File|Scan this dir for additional \.ini files|memory_limit|max_execution_time|max_input_time|max_input_vars|upload_max_filesize|post_max_size|realpath_cache_size|opcache\.[a-z_]+) =>/'
    done
    probe php -v

    section 'MySQL option-file settings (selected non-secret values)'
    for config in /etc/my.cnf /etc/my.cnf.d/*.cnf; do
        [[ -f $config ]] || continue
        awk '/^[[:space:]]*\[/ {group=$0} /^[[:space:]]*!include(dir)?[[:space:]]/ {print FILENAME ":" FNR ": " $0} tolower($0) ~ /^[[:space:]]*(loose[-_])?(join[-_]buffer[-_]size|sort[-_]buffer[-_]size|innodb[-_]buffer[-_]pool[-_]size|max[-_]connections)[[:space:]]*=/ {print FILENAME ":" FNR ": " group " " $0}' "$config"
    done
    section 'MySQL live configuration, resource counters and setting sources'
    mysql_probe <<'SQL'
SHOW GLOBAL VARIABLES WHERE Variable_name REGEXP '^(innodb_buffer_pool_(size|instances|chunk_size)|innodb_log_buffer_size|innodb_redo_log_capacity|innodb_flush_method|innodb_dedicated_server|key_buffer_size|max_connections|max_user_connections|thread_cache_size|thread_stack|table_open_cache|table_open_cache_instances|table_definition_cache|open_files_limit|sort_buffer_size|join_buffer_size|read_buffer_size|read_rnd_buffer_size|net_buffer_length|max_allowed_packet|tmp_table_size|max_heap_table_size|internal_tmp_mem_storage_engine|temptable_max_ram|temptable_max_mmap|performance_schema|mysqlx_max_connections|datadir|socket|sql_mode|log_error|slow_query_log|long_query_time|innodb_lock_wait_timeout|lock_wait_timeout|lower_case_table_names|event_scheduler|wait_timeout)$';
SHOW GLOBAL STATUS WHERE Variable_name REGEXP '^(Uptime|Queries|Questions|Select_full_join|Select_full_range_join|Select_range_check|Select_scan|Sort_merge_passes|Sort_range|Sort_rows|Sort_scan|Threads_.*|Max_used_connections|Connections|Connection_errors_.*|Created_tmp_.*|Open_tables|Opened_tables|Open_table_definitions|Innodb_buffer_pool_(pages_total|pages_free|pages_dirty|read_requests|reads|wait_free)|Aborted_.*|Innodb_row_lock_.*|Innodb_deadlocks|Slow_queries|Bytes_received|Bytes_sent)$';
SELECT COUNT(*) AS heurist_databases FROM information_schema.SCHEMATA WHERE LEFT(SCHEMA_NAME,4)='hdb_';
SET @q=IF(EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema='performance_schema' AND table_name='variables_info'), 'SELECT VARIABLE_NAME, VARIABLE_SOURCE, VARIABLE_PATH FROM performance_schema.variables_info WHERE VARIABLE_NAME IN (''join_buffer_size'',''sort_buffer_size'',''innodb_buffer_pool_size'',''max_connections'')', 'SELECT ''Setting source metadata unavailable'' AS note');
PREPARE report_stmt FROM @q;
EXECUTE report_stmt;
DEALLOCATE PREPARE report_stmt;
SQL

    section 'Heurist deployments, filestore and backup paths'
    probe id apache
    probe getent group heurist
    probe getenforce
    for path in "$app_root" "$base/heurist" "$base/h7-alpha" "$base/h7-test" "$base/h7dev" "$base/HEURIST_FILESTORE" /data/BACKUP /data/BACKUP/ARCHIVE /srv/BACKUP /srv/BACKUP/ARCHIVE /var/lib/heurist-server-monitor; do
        if [[ ! -e $path && ! -L $path ]]; then printf 'Not present: %s\n' "$path"; continue; fi
        probe stat -c '%A %a %U:%G %y %n' "$path"
        probe namei -l "$path"
    done
    for path in "$app_root" "$base/heurist" "$base/h7-alpha" "$base/h7-test"; do
        [[ -d $path ]] || continue
        probe stat -c '%A %U:%G %y %n' "$path/index.php" "$path/configIni.php" "$path/hclient/bundles" "$path/server_management/code_setup_and_monitor/server-config-report.sh"
        [[ ! -e $path/.git ]] || probe git -C "$path" rev-parse HEAD
    done
    # Test effective access without creating files; only sample 25 DB directories
    # to avoid a costly traversal of thousands of databases on a busy server.
    if id apache >/dev/null 2>&1 && [[ -d $base/HEURIST_FILESTORE ]]; then
        n=0
        for path in "$base/HEURIST_FILESTORE" "$base/HEURIST_FILESTORE"/*/; do
            [[ -d $path ]] || continue
            if runuser -u apache -- test -w "$path" && runuser -u apache -- test -x "$path"; then printf 'Apache writable/traversable: %s\n' "$path"; else printf 'Apache blocked: %s\n' "$path"; fi
            (( ++n >= 26 )) && break
        done
        printf 'Sampled %s filestore directories; not a full permissions audit.\n' "$n"
        for path in "$base/HEURIST_FILESTORE"/_FLAG_ONCE_PER_DAY_* "$base/HEURIST_FILESTORE"/FLAG_ONCE_PER_DAY_* "$base/HEURIST_FILESTORE"/once_per_day_* "$base/HEURIST_FILESTORE"/flag_*; do probe stat -c '%A %U:%G %y %n' "$path"; done
    fi
    section 'Cron schedules, maintenance and systemd timers'
    # Extract schedule and script basename only: do not print arguments or
    # environment assignments (older installations may have inline passwords).
    crontab -l 2>&1 | awk '/^[ \t]*#/ {next} /^[ \t]*([0-9*]|@)/ && match($0,/[[:alnum:]_-]+\.(sh|php)/) {script=substr($0,RSTART,RLENGTH); if($1 ~ /^@/) print $1,script; else print $1,$2,$3,$4,$5,script; next} /no crontab/ {print}'
    probe systemctl list-timers --all --no-pager
    probe systemctl is-active crond

    section 'Recent service warnings (last 24 hours, maximum 250 entries)'
    # Journal and error excerpts can contain data/URLs; private report only.
    probe journalctl --since '24 hours ago' -p warning -n 250 --no-pager -o short-iso -u httpd -u mysqld -u php-fpm -u 'php*-php-fpm.service'
    section 'Recent cron events (last 24 hours; command arguments omitted)'
    timeout 15 journalctl -u crond --since '24 hours ago' -n 100 --no-pager -o short-iso | sed -E 's/(CMD(END)?|CMDOUT) .*/\1 [omitted]/'
    section 'Kernel warnings and seven-day OOM history'
    probe journalctl -k --since '24 hours ago' -p warning -n 100 --no-pager -o short-iso
    timeout 15 journalctl -k --since '7 days ago' --no-pager -o short-iso | awk 'tolower($0) ~ /oom-kill|out of memory|killed process|memory cgroup out of memory|page allocation failure/' | tail -n 150
    section 'Apache, PHP-FPM and MySQL error/slow logs (last 100 lines per file)'
    logs=(/var/log/httpd/*error*log /var/log/httpd/*error_log /var/log/php-fpm/*log /var/opt/remi/php*/log/php-fpm/*log /var/log/mysqld.log /var/log/mysql/error.log)
    # Include explicitly configured PHP slow/error logs, but not request access logs.
    while IFS= read -r log; do [[ $log == /* && -f $log ]] && logs+=("$log"); done < <(
        for config in "${configs[@]}"; do [[ -f $config ]] && awk -F= '/^[[:space:]]*(slowlog|error_log|php_admin_value\[error_log\])[[:space:]]*=/ {v=$2; sub(/;.*/,"",v); gsub(/^[ \t]+|[ \t]+$/,"",v); print v}' "$config"; done)
    declare -A seenlogs=(); n=0
    for log in "${logs[@]}"; do
        [[ -f $log && $log != *access* ]] || continue
        path=$(realpath "$log") || continue
        [[ ${seenlogs[$path]:-} ]] && continue
        seenlogs[$path]=1
        probe tail -n 100 "$log"
        (( ++n >= 30 )) && { echo '[Log file limit reached]'; break; }
    done
    section 'Web request counts by endpoint, response code and minute'
    # Aggregate only; omit client addresses, query strings, cookies and referrers.
    # Combined/common Apache formats: last 10,000 lines of each current log,
    # not a fixed-duration window. Record the observed range for interpretation.
    n=0
    for log in /var/log/httpd/*access*log /var/log/httpd/*access_log; do
        [[ -f $log ]] || continue
        path=$(realpath "$log") || continue
        [[ ${seenlogs[$path]:-} ]] && continue
        seenlogs[$path]=1
        printf '\n--- %s ---\n' "$log"
        timeout 10 tail -n 10000 "$log" > "$work_dir/access"
        awk -F '"' '{split($2,r," "); split(r[2],u,"?"); k=split(u[1],p,"/"); endpoint=(p[k] ~ /^[[:alnum:]_-]+\.php$/ ? p[k] : "other"); split($3,s," "); if(s[1] ~ /^[0-9][0-9][0-9]$/) print endpoint,s[1]}' "$work_dir/access" | sort | uniq -c | sort -nr | head -n 40
        printf 'Busiest endpoint/minute combinations (PHP scripts only):\n'
        awk -F '"' '{split($2,r," "); split(r[2],u,"?"); k=split(u[1],p,"/"); if(p[k] ~ /^[[:alnum:]_-]+\.php$/ && match($1,/\[[0-9][0-9]\/[A-Za-z][A-Za-z][A-Za-z]\/[0-9][0-9][0-9][0-9]:[0-9][0-9]:[0-9][0-9]/)) print substr($1,RSTART+1,17),p[k]}' "$work_dir/access" | sort | uniq -c | sort -nr | head -n 25
        printf 'Busiest minutes (count, Apache timestamp without seconds):\n'
        awk 'match($0,/\[[0-9][0-9]\/[A-Za-z][A-Za-z][A-Za-z]\/[0-9][0-9][0-9][0-9]:[0-9][0-9]:[0-9][0-9]/) {print substr($0,RSTART+1,17)}' "$work_dir/access" | sort | uniq -c | sort -nr | head -n 20
        awk 'match($0,/\[[^]]+\]/) {t=substr($0,RSTART,RLENGTH); if(!first) first=t; last=t} END {print "Observed log range:",first,last}' "$work_dir/access"
        (( ++n >= 15 )) && { echo '[Access log file limit reached]'; break; }
    done
    section 'End of collection'
    date -Is
}

# Preserve h7dev's baseline/diff workflow. Delimit explicitly rather than
# depending on a fixed number of header lines. Lock across cron/manual runs.
begin_marker='========== BEGIN INITIAL FULL REPORT =========='
end_marker='========== END OF INITIAL FULL REPORT =========='
current=$work_dir/current
baseline=$work_dir/baseline
changes=$work_dir/changes
write_sample() (
    exec 9<"$report_dir" || exit 1
    if ! flock -n -x 9; then echo 'Another report sample is in progress.' >&2; exit 1; fi
    sample_time=$(date -Is)
    report=${active_report:-}
    if [[ -z $report ]] && ! "$start_new"; then
        reports=("$report_dir"/server-config-report-????-??-??_??????-?????????.txt)
        if (( ${#reports[@]} )); then report=${reports[${#reports[@]}-1]}; fi
    fi
    # A full baseline or diff is assembled privately before publication.
    collect_report > "$current" 2>&1
    if [[ -z $report ]]; then
        report="$report_dir/server-config-report-$(date +%F_%H%M%S-%N).txt"
        {
            printf 'Heurist server report\nServer: %s\nDate/time: %s\nReport file: %s\nScript: %s\n' "$server_name" "$sample_time" "$report" "$script_path"
            printf 'Confidential diagnostic information. Review before sharing.\n%s\n' "$begin_marker"
            cat "$current"
            printf '%s\n' "$end_marker"
        } > "$work_dir/full" || exit 1
        # No overwrite of existing filenames, even if clock changes.
        (set -o noclobber; cat "$work_dir/full" > "$report") || exit 1
    else
        if [[ ! -f $report || -L $report || ! -O $report || $(stat -c %a "$report") != 600 ]]; then echo "Unsafe report: $report" >&2; exit 1; fi
        awk -v begin="$begin_marker" -v end="$end_marker" '$0==begin {inside=1;next} $0==end && inside {done=1;exit} inside {print} END {if(!done) exit 1}' "$report" > "$baseline" || { echo 'Missing baseline; run with new.' >&2; exit 1; }
        diff -U0 --label 'Initial report' --label 'Current sample' "$baseline" "$current" > "$changes"
        rc=$?; (( rc <= 1 )) || exit "$rc"
        { printf '\n========== SAMPLE %s ==========\n' "$sample_time"; cat "$changes"; } >> "$report" || exit 1
    fi
    # Retain only report files matching our naming convention, older than 30 days.
    # Never remove the current report, unrelated files, symlinks or directories.
    find "$report_dir" -maxdepth 1 -type f -user root -name 'server-config-report-????-??-??_??????-?????????.txt' ! -path "$report" -mtime +29 -delete
    printf '%s\n' "$report" > "$work_dir/active"
    printf 'Report updated: %s\n' "$report"
)
active_report=
while :; do
    sample_started=$SECONDS
    write_sample || exit $?
    read -r active_report < "$work_dir/active" || exit 1
    start_new=false
    (( interval == 0 )) && break
    remaining=$((interval - (SECONDS - sample_started)))
    (( remaining <= 0 )) || sleep "$remaining"
done
