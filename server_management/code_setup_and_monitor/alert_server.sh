#!/bin/bash
########################################################################
# Monitor load average, /srv disk usage, PHP-FPM capacity and Heurist HTTPS.
# Each alert has its own hourly interval, including across recoveries.
# Usage: alert_server.sh [--check-setup | --test-mail]
# --check-setup reports prerequisites without sending mail.
# --test-mail bypasses metric checks and timers and sends a diagnostic email.
# A successful mail command means accepted locally, not confirmed delivery.
########################################################################
set -u
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
export LC_ALL=C
umask 077

# Defaults can be overridden in the cron entry if the two servers differ.
CPU_THRESHOLD=${CPU_THRESHOLD:-2.0}
DISK_THRESHOLD=${DISK_THRESHOLD:-92}
DISK_PATH=${DISK_PATH:-/srv}
REMINDER_SECONDS=${REMINDER_SECONDS:-3600}
STATE_DIR=${STATE_DIR:-/var/lib/heurist-server-monitor}
FPM_POOL=${FPM_POOL:-www}
FPM_SERVICE=${FPM_SERVICE:-}
FPM_STATUS_SOCKET=${FPM_STATUS_SOCKET:-}
FPM_STATUS_PATH=${FPM_STATUS_PATH:-}
FPM_MAX_CHILDREN=${FPM_MAX_CHILDREN:-}
FPM_THRESHOLD=${FPM_THRESHOLD:-95}

RECIPIENTS=(ian.johnson.heurist@gmail.com info.heurist@gmail.com support@heuristnetwork.org)
SERVER_NAME=$(hostname -f 2>/dev/null) || SERVER_NAME=$(hostname)

HEURIST_URL=${HEURIST_URL:-}
HEURIST_LIST_URL=${HEURIST_LIST_URL:-}
HEURIST_HOME_PATTERN=${HEURIST_HOME_PATTERN:-Find your database}
HEURIST_LIST_PATTERN=${HEURIST_LIST_PATTERN:-'<a[[:space:]][^>]*href[[:space:]]*=[^>]*[?]db=[^">[:space:]]+'}

error() { printf '[ERROR] %s\n' "$*" >&2; }
if [[ $# -gt 1 || ( $# -eq 1 && $1 != --test-mail && $1 != --check-setup ) ]]; then
    error "Usage: $0 [--check-setup | --test-mail]"
    exit 2
fi
CHECK_SETUP=0
[[ ${1:-} == --check-setup ]] && CHECK_SETUP=1

setup_result() {
    local status=$1
    shift
    if (( CHECK_SETUP )); then printf '[%s] %s\n' "$status" "$*"; fi
}

send_mail() {
    local subject=$1 body=$2
    if mail -s "$subject" "${RECIPIENTS[@]}" < "$body"; then
        return 0
    else
        local status=$?
        error "mail failed (exit $status): $subject"
        return "$status"
    fi
}

WORK_DIR=$(mktemp -d) || exit 1
BODY="$WORK_DIR/mail"
trap 'rm -rf -- "$WORK_DIR"' EXIT
if [[ ${1:-} == --test-mail ]]; then
    if ! command -v mail >/dev/null; then
        error "Install the mail command (sudo dnf install s-nail)."
        exit 1
    fi
    {
        echo "Heurist server monitor test on $SERVER_NAME"
        date '+%Y-%m-%d %H:%M:%S %z'
        echo "Mail executable: $(command -v mail)"
        echo "Recipients: ${RECIPIENTS[*]}"
        echo "This test bypasses all thresholds and reminder timers."
    } > "$BODY"
    send_mail "Heurist monitor TEST on $SERVER_NAME" "$BODY"
    exit $?
fi

if [[ ! $REMINDER_SECONDS =~ ^[1-9][0-9]*$ ||
      ( -n $FPM_MAX_CHILDREN && ! $FPM_MAX_CHILDREN =~ ^[1-9][0-9]*$ ) ||
      ! $FPM_THRESHOLD =~ ^([1-9][0-9]?|100)$ ||
      ! $CPU_THRESHOLD =~ ^[0-9]+([.][0-9]+)?$ ||
      ! $DISK_THRESHOLD =~ ^([1-9][0-9]?|100)$ ]]; then
    error "Invalid reminder interval, threshold, or PHP-FPM worker limit"
    exit 2
fi

FAILED=0
STATE_READY=0
MAIL_READY=0
if command -v mail >/dev/null; then
    MAIL_READY=1
    setup_result OK "mail is installed. Use --test-mail to verify delivery through the local mail relay."
else
    setup_result FIX "Install mail (sudo dnf install s-nail), then configure the local mail relay."
    (( CHECK_SETUP )) || error "Install mail (sudo dnf install s-nail), then configure the local mail relay."
    FAILED=1
fi

if command -v flock >/dev/null &&
   mkdir -p -- "$STATE_DIR" && [[ -w $STATE_DIR ]] && { exec 9> "$STATE_DIR/monitor.lock"; }; then
    flock -n -E 75 9
    lock_status=$?
    if (( lock_status == 75 )); then
        if (( CHECK_SETUP )); then error "Monitor already running. Retry --check-setup when it finishes."; exit 1; fi
        exit "$FAILED"
    elif (( lock_status == 0 )); then
        STATE_READY=1
        setup_result OK "Alert state directory is writable: $STATE_DIR"
    else
        setup_result FIX "Cannot lock $STATE_DIR/monitor.lock. Use a writable local filesystem for STATE_DIR."
        (( CHECK_SETUP )) || error "Cannot lock $STATE_DIR/monitor.lock."
        FAILED=1
    fi
else
    setup_result FIX "Install util-linux for flock and run from root's crontab, or make $STATE_DIR writable by the cron user."
    (( CHECK_SETUP )) || error "Check flock and write permissions on $STATE_DIR."
    FAILED=1
fi
NOW=$(date +%s)

write_state() {
    local path=$1 value=$2
    (( STATE_READY )) || return 0
    if ! { printf '%s\n' "$value" > "$path.tmp" && mv -f -- "$path.tmp" "$path"; }; then
        error "Cannot update $path"
        FAILED=1
    fi
}

should_send_alert() {
    local previous
    (( STATE_READY )) || return 1
    previous=$(cat "$1" 2>/dev/null) || return 0
    [[ $previous =~ ^(0|[1-9][0-9]*)$ ]] || return 0
    (( NOW < previous || NOW - previous >= REMINDER_SECONDS ))
}

alert() {
    local key=$1 subject=$2 report=$3
    shift 3
    (( ! CHECK_SETUP && MAIL_READY && STATE_READY )) || return 0
    "$report" "$@" > "$BODY"
    if send_mail "$subject on $SERVER_NAME" "$BODY"; then
        write_state "$STATE_DIR/$key.ts" "$NOW"
    else
        FAILED=1
    fi
}

# Store every valid sample, including values below threshold.
# A previous sample of zero cannot establish a doubling.
sample_doubled() {
    local key=$1 current=$2 previous
    previous=$(cat "$STATE_DIR/$key.value" 2>/dev/null) || previous=''
    write_state "$STATE_DIR/$key.value" "$current"
    [[ $previous =~ ^[0-9]+([.][0-9]+)?$ ]] &&
        awk -v current="$current" -v previous="$previous" \
            'BEGIN {exit !(previous > 0 && current >= 2 * previous)}'
}

cpu_report() {
    echo "CPU/load alert on $SERVER_NAME"
    echo "1-minute load average: $CPU_LOAD (threshold: > $CPU_THRESHOLD)"
    echo
    echo "Load average includes tasks blocked on I/O."
    echo
    echo "Top snapshot (first 20 lines):"
    top -bn1 | head -n 20
    echo
    echo "Top 10 processes by CPU (ps lifetime average):"
    ps -eo pcpu,pid,user,args --sort=-pcpu | head -n 11
}

CPU_LOAD=$(awk '{print $1}' /proc/loadavg)
if [[ $CPU_LOAD =~ ^[0-9]+([.][0-9]+)?$ ]]; then
    setup_result OK "Linux load average is readable: $CPU_LOAD"
    CPU_DOUBLED=0
    if (( ! CHECK_SETUP )) && sample_doubled cpu "$CPU_LOAD"; then CPU_DOUBLED=1; fi
    if awk -v avg="$CPU_LOAD" -v threshold="$CPU_THRESHOLD" 'BEGIN {exit !(avg > threshold)}' &&
       { (( CPU_DOUBLED )) || should_send_alert "$STATE_DIR/cpu.ts"; }; then
        alert cpu "Heurist CPU Load Alert [$CPU_LOAD]" cpu_report
    fi
else
    setup_result FIX "Make /proc/loadavg readable in the cron environment."
    (( CHECK_SETUP )) || error "Cannot read valid load average from /proc/loadavg"
    FAILED=1
fi

disk_report() {
    echo "$DISK_PATH usage: $DISK_USE% (threshold: >= $DISK_THRESHOLD%)"
    echo
    df -H
}

if DISK_REPORT=$(df -P -- "$DISK_PATH"); then
    DISK_USE=$(awk 'NR==2 {gsub(/%/, "", $5); print $5}' <<< "$DISK_REPORT")
    if [[ $DISK_USE =~ ^[0-9]+$ ]]; then
        setup_result OK "$DISK_PATH is readable ($DISK_USE% used). Set DISK_PATH if Heurist data is on a different filesystem."
        DISK_DOUBLED=0
        if (( ! CHECK_SETUP )) && sample_doubled disk "$DISK_USE"; then DISK_DOUBLED=1; fi
        if (( DISK_USE >= DISK_THRESHOLD )) &&
           { (( DISK_DOUBLED )) || should_send_alert "$STATE_DIR/disk.ts"; }; then
            alert disk "Heurist Disk Usage Alert [$DISK_USE%]" disk_report
        fi
    else
        setup_result FIX "Run df -P on the Heurist data filesystem and set DISK_PATH to a readable directory there."
        (( CHECK_SETUP )) || error "Cannot parse disk usage for $DISK_PATH"
        FAILED=1
    fi
else
    setup_result FIX "Set DISK_PATH to an existing directory on the filesystem that stores Heurist data."
    (( CHECK_SETUP )) || error "df failed for $DISK_PATH"
    FAILED=1
fi

pool_report() {
    printf 'Active workers: %s of %s (alert threshold: %s%%)\n\n' \
        "$FPM_ACTIVE" "$FPM_MAX_CHILDREN" "$FPM_THRESHOLD"
    printf '%s\n' "$FPM_STATUS"
}

report_issue() { printf '%s\n' "$1"; }

check_page() {
    local url=$1 pattern=$2 status effective
    if ! status=$(curl --silent --show-error --location --max-redirs 5 \
        --proto '=https' --proto-redir '=https' --connect-timeout 4 --max-time 10 \
        --output "$WORK_DIR/page" --write-out '%{http_code} %{url_effective}' \
        "$url" 2>"$WORK_DIR/curl-error"); then
        printf '%s: %s\n' "$url" "$(cat "$WORK_DIR/curl-error")"
        return 1
    fi
    effective=${status#* }
    if [[ ${status%% *} != 200 ]]; then
        printf '%s: HTTP %s at %s\n' "$url" "${status%% *}" "$effective"
        return 1
    fi
    if ! grep -Eiq -- "$pattern" "$WORK_DIR/page"; then
        printf '%s: HTTP 200 at %s, but expected page content is missing (%s)\n' \
            "$url" "$effective" "$pattern"
        return 1
    fi
}

# Read the effective configuration, including PHP-FPM's include files.
discover_pool() {
    local unit pid args binary conf dump matches=0 selected='' key value line
    local -a units overrides
    if [[ -n $FPM_STATUS_SOCKET && -n $FPM_STATUS_PATH && -n $FPM_MAX_CHILDREN ]]; then
        return 0
    fi
    if [[ -n $FPM_SERVICE ]]; then
        units=("$FPM_SERVICE")
    else
        mapfile -t units < <(systemctl list-units --type=service --state=running \
            --no-legend --plain 'php*fpm.service' 2>/dev/null | awk '{print $1}')
    fi

    for unit in "${units[@]}"; do
        pid=$(systemctl show -p MainPID --value "$unit" 2>/dev/null)
        [[ $pid =~ ^[1-9][0-9]*$ ]] || continue
        binary=$(readlink -f "/proc/$pid/exe") || continue
        args=$(ps -p "$pid" -o args=)
        overrides=()
        if [[ $args =~ master[[:space:]]process[[:space:]]\((/[^\)]+)\) ]]; then
            conf=${BASH_REMATCH[1]}
            overrides=(-y "$conf")
        fi
        dump=$(timeout -k 1s 5s "$binary" -tt "${overrides[@]}" 2>&1) || continue
        dump=$(awk -v pool="$FPM_POOL" '
            /NOTICE:/ {
                sub(/^.*NOTICE:[[:space:]]*/, "")
                if (/^\[[^]]+\]$/) in_pool = ($0 == "[" pool "]")
                if (in_pool) print
            }
        ' <<< "$dump")
        [[ -n $dump ]] || continue
        (( matches += 1 ))
        selected=$unit
        FPM_POOL_CONFIG=$dump
    done

    if (( matches == 0 )); then
        POOL_ISSUE="Could not read the [$FPM_POOL] pool of a running PHP-FPM service. Run as root and check systemctl status for PHP-FPM. Set FPM_POOL for a differently named pool or FPM_SERVICE for a unit outside the php*fpm.service naming pattern."
        return 1
    fi
    if (( matches > 1 )); then
        POOL_ISSUE="More than one running PHP-FPM service has a [$FPM_POOL] pool. Set FPM_SERVICE to the unit serving Heurist."
        return 1
    fi
    while IFS= read -r line; do
        [[ $line =~ ^([a-z._]+)[[:space:]]*=[[:space:]]*(.*)$ ]] || continue
        key=${BASH_REMATCH[1]}
        value=${BASH_REMATCH[2]}
        [[ -n $value && $value != undefined ]] || continue
        case "$key" in
            pm.max_children) FPM_MAX_CHILDREN=${FPM_MAX_CHILDREN:-$value} ;;
            pm.status_path) FPM_STATUS_PATH=${FPM_STATUS_PATH:-$value} ;;
            pm.status_listen) FPM_STATUS_SOCKET=${FPM_STATUS_SOCKET:-$value} ;;
            listen) FPM_MAIN_LISTEN=$value ;;
        esac
    done <<< "$FPM_POOL_CONFIG"
    FPM_SERVICE=$selected
}

read_pool_status() {
    local reported_pool suggestion
    if ! command -v cgi-fcgi >/dev/null; then
        POOL_ISSUE="Install cgi-fcgi with sudo dnf install /usr/bin/cgi-fcgi (enable EPEL if DNF cannot find it)."
        return 1
    fi
    discover_pool || return 1
    if [[ ! $FPM_MAX_CHILDREN =~ ^[1-9][0-9]*$ ]]; then
        POOL_ISSUE="Set a positive pm.max_children in the [$FPM_POOL] pool configuration and reload ${FPM_SERVICE:-PHP-FPM}."
        return 1
    fi
    if [[ $FPM_STATUS_PATH != /* || $FPM_STATUS_SOCKET != /* ]]; then
        suggestion=${FPM_MAIN_LISTEN:-/run/php-fpm/www.sock}
        [[ $suggestion == /* ]] || suggestion=/run/php-fpm/www.sock
        POOL_ISSUE=$(printf 'In [%s], configure a dedicated local status socket, then validate and reload %s:\n  pm.status_path = %s\n  pm.status_listen = %s' \
            "$FPM_POOL" "${FPM_SERVICE:-PHP-FPM}" "${FPM_STATUS_PATH:-/fpm-status}" "${suggestion%.sock}-status.sock")
        return 1
    fi
    if [[ ! -S $FPM_STATUS_SOCKET ]]; then
        POOL_ISSUE="Status socket $FPM_STATUS_SOCKET is missing. Check the socket directory and reload ${FPM_SERVICE:-PHP-FPM} after validating its configuration."
        return 1
    fi
    if ! FPM_STATUS=$(REQUEST_METHOD=GET SCRIPT_NAME="$FPM_STATUS_PATH" \
        SCRIPT_FILENAME="$FPM_STATUS_PATH" REQUEST_URI="$FPM_STATUS_PATH" \
        QUERY_STRING='' timeout -k 1s 5s cgi-fcgi -bind -connect "$FPM_STATUS_SOCKET" 2>&1); then
        POOL_ISSUE="Cannot read $FPM_STATUS_SOCKET. Run as root and check the socket permissions and PHP-FPM journal. FastCGI response: $FPM_STATUS"
        return 1
    fi
    reported_pool=$(awk -F ': *' '$1 == "pool" {gsub(/\r/, "", $2); print $2}' <<< "$FPM_STATUS")
    FPM_ACTIVE=$(awk -F ': *' '$1 == "active processes" {gsub(/\r/, "", $2); print $2}' <<< "$FPM_STATUS")
    if [[ $reported_pool != "$FPM_POOL" || ! $FPM_ACTIVE =~ ^(0|[1-9][0-9]*)$ ]]; then
        POOL_ISSUE="Unexpected status response from $FPM_STATUS_SOCKET. Check that pm.status_path and pm.status_listen belong to [$FPM_POOL] and reload ${FPM_SERVICE:-PHP-FPM}."
        return 1
    fi
}

check_website() {
    check_page "${1%/}/" "$HEURIST_HOME_PATTERN" &&
        check_page "${HEURIST_LIST_URL:-${1%/}/startup/listDatabases.php}" "$HEURIST_LIST_PATTERN"
}

# List Apache's HTTPS virtual host names, including explicit aliases.
https_vhosts() {
    local apache dump
    apache=$(command -v apachectl || command -v httpd || command -v apache2ctl) || return 0
    dump=$(timeout -k 1s 5s "$apache" -S 2>&1) || return 0
    awk '
        /^[^[:space:]]/ { tls = ($1 ~ /:443$/) }
        $1 ~ /:443$/ && $2 != "is" {print $2}
        $1 == "port" && $3 == "namevhost" {
            tls = ($2 == 443)
            if (tls) print $4
        }
        tls && $1 == "alias" {print $2}
    ' <<< "$dump"
}

resolve_website() {
    local cached host candidate issue first_issue='' attempts=0
    local -A seen=()
    if ! command -v curl >/dev/null; then
        WEB_ISSUE="Install curl (sudo dnf install curl) to enable the HTTPS check."
        return 1
    fi
    if [[ -n $HEURIST_URL ]]; then
        WEB_ISSUE=$(check_website "$HEURIST_URL")
        return $?
    fi
    if [[ -r $STATE_DIR/web.url ]]; then
        read -r cached < "$STATE_DIR/web.url"
        if [[ $cached == https://*/heurist ]]; then
            HEURIST_URL=$cached
            WEB_ISSUE=$(check_website "$HEURIST_URL")
            return $?
        fi
    fi
    while IFS= read -r host; do
        host=${host,,}
        [[ $host =~ ^[a-z0-9][a-z0-9.-]*\.[a-z][a-z0-9-]*$ && ! ${seen[$host]+yes} ]] || continue
        seen[$host]=1
        candidate="https://$host/heurist"
        if issue=$(check_website "$candidate"); then
            HEURIST_URL=$candidate
            write_state "$STATE_DIR/web.url" "$candidate"
            return 0
        fi
        [[ -n $first_issue ]] || first_issue=$issue
        (( attempts += 1 ))
        if (( attempts >= 8 )); then break; fi
    done < <(printf '%s\n' "$SERVER_NAME"; https_vhosts)
    WEB_ISSUE="No Heurist site verified using the server hostname or Apache HTTPS virtual hosts. Check HTTPS, DNS and the site's ServerName. If the public name is only configured on a reverse proxy, set HEURIST_URL in cron."
    if [[ -n $first_issue ]]; then WEB_ISSUE+=$'\n'"First failed probe: $first_issue"; fi
    return 1
}

if read_pool_status; then
    setup_result OK "[$FPM_POOL] on ${FPM_SERVICE:-PHP-FPM}: $FPM_ACTIVE/$FPM_MAX_CHILDREN busy; status at $FPM_STATUS_SOCKET ($FPM_STATUS_PATH)."
    if (( 100 * FPM_ACTIVE >= FPM_THRESHOLD * FPM_MAX_CHILDREN )) &&
       should_send_alert "$STATE_DIR/fpm.ts"; then
        alert fpm "Heurist PHP-FPM Pool Alert [$FPM_ACTIVE/$FPM_MAX_CHILDREN busy]" pool_report
    fi
elif (( CHECK_SETUP )); then
    setup_result FIX "$POOL_ISSUE"
    FAILED=1
elif should_send_alert "$STATE_DIR/fpm-status.ts"; then
    alert fpm-status "Heurist PHP-FPM Status Check Failed" report_issue "$POOL_ISSUE"
fi

if resolve_website; then
    setup_result OK "$HEURIST_URL/ and the live database-list page returned the expected content."
elif (( CHECK_SETUP )); then
    setup_result FIX "$WEB_ISSUE"
    FAILED=1
elif should_send_alert "$STATE_DIR/web.ts"; then
    alert web "Heurist Web Service Alert" report_issue "$WEB_ISSUE"
fi

exit "$FAILED"
