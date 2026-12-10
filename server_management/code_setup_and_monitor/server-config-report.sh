#!/usr/bin/env bash
#
# Collect a read-only configuration and memory report for the Huma-Num
# Heurist servers (CentOS 7 or Rocky Linux, Apache, PHP-FPM and MySQL).
#
# See the usage block below for arguments, storage and cron examples.

usage() {
    cat <<'USAGE'

Usage: bash server-config-report.sh INTERVAL [new] [--password MYSQL_ROOT_PASSWORD]

Specify whole minutes between samples. Use 0 for one sample and exit.
Use 5 for a foreground sample every five minutes. Stop with Ctrl+C.

new         Start a new report on the first sample of this invocation.
            Otherwise append to the latest report.

--password  Optional MySQL root password. Prefer the hidden terminal prompt.
            A password in arguments can appear in history and process listings.

Reports go in /var/www/html/HEURIST if it exists, or the running user's home
directory otherwise. A new report is created if none exists. Each report begins
with a full baseline. Later samples append a timestamp and a diff against that
same baseline.

Start a fresh baseline interactively:
    sudo bash /var/www/html/HEURIST/server-config-report.sh 0 new

Example root crontab entry for sampling every five minutes:
    */5 * * * * /bin/bash /var/www/html/HEURIST/server-config-report.sh 0

Leave out "new" in the recurring entry so all samples go into the same report.
Without a terminal or a password argument, MySQL uses the running account's
local client credentials (for example a mysql_config_editor login path or
socket authentication). The rest of the report is collected if MySQL fails.
Run cron as root or use an account with noninteractive sudo access.

USAGE
}

if (( $# == 0 )) || [[ "$1" == --help || "$1" == -h ]]; then
    usage
    exit 0
fi
if [[ ! "$1" =~ ^[0-9]{1,9}$ ]]; then
    usage >&2
    exit 2
fi
interval=$((10#$1 * 60))
shift

start_new=false
if [[ ${1:-} == new ]]; then
    start_new=true
    shift
fi
if (( $# > 0 )) && { (( $# != 2 )) || [[ "$1" != --password ]]; }; then
    usage >&2
    exit 2
fi

export LC_ALL=C
umask 077
set -o noclobber
shopt -s nullglob
report_dir=/var/www/html/HEURIST
[[ -d "$report_dir" ]] || report_dir=$HOME
if [[ ! -d "$report_dir" || ! -w "$report_dir" ]]; then
    printf 'Report directory is unavailable or unwritable: %s\n' "$report_dir" >&2
    exit 1
fi

privileged=()
if (( EUID != 0 )); then
    if [[ -t 0 ]]; then
        sudo -v || exit 1
    else
        sudo -n -v || exit 1
    fi
    privileged=(sudo -n)
fi

work_dir=$(mktemp -d "${TMPDIR:-/tmp}/server-config-report.XXXXXXXX") || exit 1
trap 'rm -rf -- "$work_dir"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

mysql_client=(mysql)
if (( $# == 2 )) || [[ -t 0 ]]; then
    if (( $# == 2 )); then
        mysql_password=$2
        shift 2
    else
        IFS= read -r -s -p 'MySQL root password: ' mysql_password || exit 1
        printf '\n' >&2
    fi
    mysql_password=${mysql_password//\\/\\\\}
    mysql_password=${mysql_password//\"/\\\"}
    mysql_password=${mysql_password//$'\n'/\\n}
    mysql_password=${mysql_password//$'\r'/\\r}
    mysql_options="$work_dir/mysql.cnf"
    printf '[client]\npassword="%s"\n' "$mysql_password" >"$mysql_options" || exit 1
    unset mysql_password
    mysql_client+=(--defaults-file="$mysql_options")
fi

section() {
    printf '\n========== %s ==========\n' "$1"
}

collect_report() {
    section "Server and uptime"
    cat /etc/os-release
    uname -r
    uptime
    printf 'Available CPUs: '
    nproc
    systemd-detect-virt

    section "RAM, swap and memory pressure"
    free -h
    cat /proc/meminfo
    swapon --show --bytes || cat /proc/swaps
    if [[ -r /proc/pressure/memory ]]; then
        cat /proc/pressure/memory
    fi
    vmstat -w 1 6 || vmstat 1 6

    section "Kernel settings affecting memory"
    sysctl vm.swappiness vm.overcommit_memory vm.overcommit_ratio \
        vm.overcommit_kbytes vm.min_free_kbytes vm.dirty_ratio \
        vm.dirty_background_ratio vm.dirty_bytes vm.dirty_background_bytes \
        vm.max_map_count
    for setting in enabled defrag; do
        path="/sys/kernel/mm/transparent_hugepage/$setting"
        if [[ -r "$path" ]]; then
            printf '%s: ' "$path"
            cat "$path"
        fi
    done

    section "Established web connections"
    if command -v ss >/dev/null; then
        ss -nt state established '( sport = :http or sport = :https )' |
            awk 'NR > 1 { count++ } END { print count+0 }'
    fi

    section "Largest processes by resident memory"
    ps -eo pid,ppid,user,comm,rss,vsz,pmem,nlwp --sort=-rss | head -n 41

    section "Service memory, limits and restart counts"
    units=(system.slice httpd.service mysqld.service)
    while read -r unit _; do
        [[ "$unit" == *php*fpm.service ]] && units+=("$unit")
    done < <(systemctl list-units --type=service --no-legend --no-pager '*php*fpm.service')

    for unit in "${units[@]}"; do
        systemctl show "$unit" \
            -p Id -p ActiveState -p ControlGroup \
            -p MemoryAccounting -p MemoryCurrent -p MemoryPeak \
            -p MemorySwapCurrent -p MemorySwapMax \
            -p MemoryHigh -p MemoryMax -p EffectiveMemoryMax \
            -p TasksCurrent -p TasksMax -p NRestarts
        group=$(systemctl show "$unit" -p ControlGroup --value)
        if [[ "$group" == /* ]]; then
            cgroup="/sys/fs/cgroup$group"
            if [[ -r "$cgroup/memory.stat" ]]; then
                for metric in memory.stat memory.events memory.pressure; do
                    path="$cgroup/$metric"
                    if [[ -r "$path" ]]; then
                        printf '%s\n' "$path"
                        cat "$path"
                    fi
                done
            else
                cgroup="/sys/fs/cgroup/memory$group"
                for metric in memory.usage_in_bytes memory.max_usage_in_bytes \
                    memory.limit_in_bytes memory.failcnt memory.oom_control memory.stat; do
                    path="$cgroup/$metric"
                    if [[ -r "$path" ]]; then
                        printf '%s\n' "$path"
                        cat "$path"
                    fi
                done
            fi
        fi
    done

    section "Apache version, MPM and concurrency settings"
    "${privileged[@]}" httpd -v
    "${privileged[@]}" httpd -M | awk '/mpm_.*_module|proxy_fcgi_module|status_module|http2_module/'
    "${privileged[@]}" httpd -t -D DUMP_RUN_CFG
    "${privileged[@]}" awk '
        tolower($1) ~ /^(startservers|serverlimit|threadlimit|threadsperchild|maxrequestworkers|maxclients|maxconnectionsperchild|maxrequestsperchild|minspareservers|maxspareservers|minsparethreads|maxsparethreads|keepalive|keepalivetimeout|maxkeepaliverequests|timeout|proxytimeout|h2maxworkers|h2minworkers)$/ {
            print FILENAME ":" FNR ": " $0
        }
    ' /etc/httpd/conf/httpd.conf /etc/httpd/conf.modules.d/*.conf /etc/httpd/conf.d/*.conf

    section "PHP-FPM effective pool settings"
    fpm_found=false
    for fpm in /usr/sbin/php-fpm /opt/remi/php*/root/usr/sbin/php-fpm; do
        [[ -x "$fpm" ]] || continue
        fpm_found=true
        config=/etc/php-fpm.conf
        if [[ "$fpm" == /opt/remi/* ]]; then
            version_dir=${fpm#/opt/remi/}
            config="/etc/opt/remi/${version_dir%%/*}/php-fpm.conf"
        fi
        printf '\n--- %s (%s) ---\n' "$fpm" "$config"
        "${privileged[@]}" "$fpm" -v
        "${privileged[@]}" "$fpm" -tt -y "$config" 2>&1 |
            awk '
                /ERROR|WARNING|test is successful/ { print; next }
                /NOTICE:/ && /\[[^]]+\][[:space:]]*$/ { print; next }
                /NOTICE:/ && /[[:space:]](process\.max|pm(\.[[:alpha:]_]+)?|listen\.backlog|request_terminate_timeout|request_slowlog_timeout|rlimit_files)[[:space:]]*=/ { print; next }
                /NOTICE:/ && /php_(admin_)?(value|flag)\[(memory_limit|max_execution_time|max_input_time|max_input_vars|opcache\.[[:alpha:]_]+|realpath_cache_size)\][[:space:]]*=/ { print }
            '
        section "PHP settings loaded by FPM ($fpm)"
        "${privileged[@]}" "$fpm" -i 2>&1 |
            awk '/^(Loaded Configuration File|Scan this dir for additional \.ini files|memory_limit|max_execution_time|max_input_time|max_input_vars|realpath_cache_size|opcache\.[a-z_]+) =>/'
    done
    if ! "$fpm_found"; then
        printf 'No PHP-FPM executable found at the standard or Remi paths.\n'
    fi
    if command -v php >/dev/null; then
        section "PHP CLI version"
        php -v
    fi

    section "MySQL buffer settings in option files"
    mysql_configs=(/etc/my.cnf /etc/my.cnf.d/*.cnf)
    "${privileged[@]}" awk '
        /^[[:space:]]*\[/ { group = $0 }
        /^[[:space:]]*!include(dir)?[[:space:]]/ { print FILENAME ":" FNR ": " $0 }
        tolower($0) ~ /^[[:space:]]*(loose[-_])?(join[-_]buffer[-_]size|sort[-_]buffer[-_]size|innodb[-_]buffer[-_]pool[-_]size|max[-_]connections)[[:space:]]*=/ {
            print FILENAME ":" FNR ": " group " " $0
        }
    ' "${mysql_configs[@]}"

    section "MySQL live settings and counters"
    if ! "${mysql_client[@]}" \
        --protocol=SOCKET --user=root --connect-timeout=5 --batch <<'SQL'
SELECT VERSION() AS mysql_version, @@version_comment AS distribution;
SHOW GLOBAL VARIABLES WHERE Variable_name REGEXP
'^(innodb_buffer_pool_(size|instances|chunk_size)|innodb_log_buffer_size|innodb_redo_log_capacity|innodb_flush_method|innodb_dedicated_server|key_buffer_size|max_connections|max_user_connections|thread_cache_size|thread_stack|table_open_cache|table_open_cache_instances|table_definition_cache|open_files_limit|sort_buffer_size|join_buffer_size|read_buffer_size|read_rnd_buffer_size|net_buffer_length|max_allowed_packet|tmp_table_size|max_heap_table_size|internal_tmp_mem_storage_engine|temptable_max_ram|temptable_max_mmap|performance_schema|mysqlx_max_connections)$';
SHOW GLOBAL STATUS WHERE Variable_name REGEXP
'^(Uptime|Queries|Questions|Select_full_join|Select_full_range_join|Select_range_check|Select_scan|Sort_merge_passes|Sort_range|Sort_rows|Sort_scan|Threads_connected|Threads_running|Threads_cached|Threads_created|Max_used_connections|Connections|Connection_errors_max_connections|Created_tmp_tables|Created_tmp_disk_tables|Open_tables|Opened_tables|Open_table_definitions|Innodb_buffer_pool_(pages_total|pages_free|pages_dirty|read_requests|reads|wait_free))$';
SELECT 'MySQL setting sources (where supported)' AS diagnostic;
SET @report_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.tables
        WHERE table_schema = 'performance_schema' AND table_name = 'variables_info'
    ),
    'SELECT VARIABLE_NAME, VARIABLE_SOURCE, VARIABLE_PATH
     FROM performance_schema.variables_info
     WHERE VARIABLE_NAME IN (''join_buffer_size'', ''sort_buffer_size'', ''innodb_buffer_pool_size'', ''max_connections'')',
    'SELECT ''Setting source metadata unavailable on this version. See the option-file entries above.'' AS note'
);
PREPARE report_statement FROM @report_sql;
EXECUTE report_statement;
DEALLOCATE PREPARE report_statement;
SQL
    then
        printf 'MySQL collection failed. The error appears above.\n'
    fi

    section "Kernel memory and OOM messages from the last seven days"
    "${privileged[@]}" journalctl -k --since '7 days ago' --no-pager -o short-iso |
        awk 'tolower($0) ~ /oom-kill|out of memory|killed process|memory cgroup out of memory|page allocation failure/'
}

baseline_marker='========== END OF INITIAL FULL REPORT =========='
separator='----------------------------------------------------------------'
server_name=$(hostname -f 2>/dev/null || hostname)
current="$work_dir/current"
baseline="$work_dir/baseline"
changes="$work_dir/changes"

write_sample() (
    # Lock the directory itself so collectors cannot interleave their writes.
    exec 9<"$report_dir" || exit 1
    if ! flock -n -x 9; then
        printf 'Another report sample is in progress. Skipping this sample.\n' >&2
        if "$start_new"; then
            exit 1
        fi
        exit 0
    fi

    sample_time=$(date -Is)
    collect_report >|"$current" 2>&1
    report=
    if ! "$start_new"; then
        reports=("$report_dir"/server-config-report-????-??-??_??????-?????????.txt)
        if (( ${#reports[@]} )); then
            report=${reports[${#reports[@]}-1]}
        fi
    fi

    if [[ -z "$report" ]]; then
        report="$report_dir/server-config-report-$(date +%F_%H%M%S-%N).txt"
        {
            printf 'Server configuration report for %s\n%s\n%s\n\n' \
                "$server_name" "$sample_time" "$separator"
            cat "$current"
            printf '\n%s\n' "$baseline_marker"
        } >|"$work_dir/full" || exit 1
        if ! (set -o noclobber; cat "$work_dir/full" >"$report"); then
            exit 1
        fi
    else
        if [[ ! -f "$report" || -L "$report" || ! -O "$report" ]]; then
            printf 'Latest report is not a regular file owned by this account: %s\n' "$report" >&2
            exit 1
        fi
        if ! awk -v marker="$baseline_marker" '
            NR <= 4 { next }
            $0 == marker { found = 1; exit }
            { if (NR > 5) print previous; previous = $0 }
            END { if (!found) exit 1 }
        ' "$report" >|"$baseline"; then
            printf 'Baseline marker missing in %s. Run with new to start a fresh report.\n' "$report" >&2
            exit 1
        fi

        diff -U0 --label 'Initial report' --label 'Current sample' \
            "$baseline" "$current" >|"$changes"
        diff_status=$?
        if (( diff_status > 1 )); then
            exit "$diff_status"
        fi
        {
            printf '\n%s\n\n%s\n\n' "$separator" "$sample_time"
            cat "$changes"
        } >>"$report" || exit 1
    fi
    printf 'Report updated: %s\n' "$report"
)

while :; do
    sample_started=$SECONDS
    write_sample || exit $?
    start_new=false
    (( interval == 0 )) && break
    remaining=$((interval - (SECONDS - sample_started)))
    if (( remaining > 0 )); then
        sleep "$remaining"
    fi
done
