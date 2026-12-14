#!/usr/bin/env bash
#
# build_client_modules.sh - Synchronise, build and deploy independent Heurist client modules.
#
# Current source repositories:
#   - heurist-explorer (monorepo; builds and deploys six bundles in one pass:
#     heurist-explorer, heurist-data, heurist-graph, heurist-map, heurist-timeline,
#     heurist-recordview, heurist-reports)
#   - heurist-mirador4 (standalone repo with its own deploy:heurist script)
#
# Dedicated source checkouts live under /var/www/html/HEURIST.
# Built distributions are published under:
#   /var/www/html/HEURIST/h7-alpha/hclient/bundles/<module>
#
# Routine output is written to LOG_FILE. Cron receives output only on failure,
# so MAILTO sends mail only when the run is unsuccessful.

set -Eeuo pipefail

HEURIST_ROOT="${HEURIST_ROOT:-/var/www/html/HEURIST}"
DIST_ROOT="${HEURIST_CLIENT_DIST_ROOT:-$HEURIST_ROOT/h7-alpha/hclient/bundles}"
DIST_ROOT2="${HEURIST_CLIENT_DIST_ROOT2:-$HEURIST_ROOT/DISTRIBUTION/BUNDLES}"
LOG_FILE="${HEURIST_CLIENT_MODULE_LOG:-/var/log/heurist_client_modules.log}"
LOG_PREFIX="[heurist-client-modules]"
OWNER="${HEURIST_CLIENT_OWNER:-osmakov}"
GROUP="${HEURIST_CLIENT_GROUP:-heurist}"
BRANCH="${HEURIST_CLIENT_BRANCH:-main}"

# Independent distributions produced by the heurist-explorer monorepo's
# `npm run build:all` / `npm run deploy:all`.
EXPLORER_BUNDLES=(heurist-explorer heurist-data heurist-graph heurist-map heurist-timeline heurist-recordview heurist-reports)

# Override these environment variables if a repository uses a different URL.
HEURIST_EXPLORER_REPO="${HEURIST_EXPLORER_REPO:-git@github.com:HeuristNetwork/heurist-explorer.git}"
HEURIST_MIRADOR4_REPO="${HEURIST_MIRADOR4_REPO:-git@github.com:HeuristNetwork/heurist-mirador4.git}"

RUN_LOG="$(mktemp /tmp/heurist-client-modules.XXXXXX.log)"
TEE_PID=""
LOCK_FILE="${HEURIST_CLIENT_MODULE_LOCK:-/var/lock/heurist-client-modules.lock}"

# Preserve original stdout/stderr for the short cron failure report.
exec 3>&1 4>&2

cleanup_and_report() {
    local exit_code=$?

    exec 1>&- 2>&-
    if [[ -n "$TEE_PID" ]]; then
        wait "$TEE_PID" 2>/dev/null || true
    fi

    if (( exit_code != 0 )); then
        {
            echo "$LOG_PREFIX ERROR: client-module build/deployment failed (exit code $exit_code)."
            echo "$LOG_PREFIX Full log: $LOG_FILE"
            echo "$LOG_PREFIX Last 40 lines from this run:"
            tail -n 40 "$RUN_LOG"
        } >&3
    fi

    rm -f "$RUN_LOG"
    trap - EXIT
    exit "$exit_code"
}
trap cleanup_and_report EXIT

mkdir -p "$(dirname "$LOG_FILE")"
exec > >(tee -a "$RUN_LOG" >> "$LOG_FILE") 2>&1
TEE_PID=$!

echo
printf '%s %s\n' "$LOG_PREFIX" "$(date '+%Y-%m-%d %H:%M:%S %Z') Starting client-module build..."

require_command() {
    local command_name="$1"
    if ! command -v "$command_name" >/dev/null 2>&1; then
        echo "$LOG_PREFIX ERROR: required command '$command_name' is not installed." >&2
        return 1
    fi
}

check_node_version() {
    # Vite 8 requires Node >=20.19, or >=22.12 on the Node 22 line.
    node - <<'NODE'
const [major, minor] = process.versions.node.split('.').map(Number);
const ok = (major === 20 && minor >= 19) || (major === 21) || (major === 22 && minor >= 12) || major >= 23;
if (!ok) {
    console.error(`Node.js ${process.versions.node} is too old. Vite 8 requires Node.js 20.19+ or 22.12+.`);
    process.exit(1);
}
NODE
}

acquire_lock() {
    if command -v flock >/dev/null 2>&1; then
        mkdir -p "$(dirname "$LOCK_FILE")"
        exec 9>"$LOCK_FILE"
        if ! flock -n 9; then
            echo "$LOG_PREFIX ERROR: another client-module build is already running." >&2
            exit 1
        fi
    fi
}

ensure_repository() {
    local name="$1"
    local repo_url="$2"
    local repo_dir="$HEURIST_ROOT/$name"

    if [[ ! -d "$repo_dir/.git" ]]; then
        if [[ -e "$repo_dir" ]]; then
            echo "$LOG_PREFIX [$name] ERROR: $repo_dir exists but is not a git repository." >&2
            return 1
        fi
        echo "$LOG_PREFIX [$name] Cloning $repo_url..."
        git clone --branch "$BRANCH" --single-branch "$repo_url" "$repo_dir"
    fi

    echo "$LOG_PREFIX [$name] Synchronising $BRANCH..."
    git -C "$repo_dir" fetch --prune origin "$BRANCH"

    if [[ -n "$(git -C "$repo_dir" status --porcelain)" ]]; then
        echo "$LOG_PREFIX [$name] Discarding local changes."
    fi

    git -C "$repo_dir" checkout -f -B "$BRANCH" "origin/$BRANCH"
    git -C "$repo_dir" reset --hard "origin/$BRANCH"
    git -C "$repo_dir" clean -fd

    if [[ ! -f "$repo_dir/package.json" ]]; then
        echo "$LOG_PREFIX [$name] ERROR: package.json not found." >&2
        return 1
    fi
    if [[ ! -f "$repo_dir/package-lock.json" ]]; then
        echo "$LOG_PREFIX [$name] ERROR: package-lock.json is required for reproducible npm ci builds." >&2
        return 1
    fi
}

# heurist-explorer is a monorepo: one `npm ci`, one `build:all` (builds and
# verifies all six bundles), one `deploy:all` (publishes all six).
build_and_deploy_explorer() {
    local name="heurist-explorer"
    local repo_dir="$HEURIST_ROOT/$name"

    echo "$LOG_PREFIX [$name] Installing locked dependencies..."
    (
        cd "$repo_dir"
        npm ci --no-audit --no-fund

        # Vite is intentionally project-local. Do not require/install a global Vite.
        if [[ -x node_modules/.bin/vite ]]; then
            echo "$LOG_PREFIX [$name] Vite: $(node_modules/.bin/vite --version)"
        fi

        echo "$LOG_PREFIX [$name] Building all bundles..."
        npm run build:all

        echo "$LOG_PREFIX [$name] Deploying all bundles..."
        HEURIST_CLIENT_DIST_ROOT="$DIST_ROOT" npm run deploy:all
    )

    local bundle
    for bundle in "${EXPLORER_BUNDLES[@]}"; do
        if [[ ! -d "$DIST_ROOT/$bundle" ]]; then
            echo "$LOG_PREFIX [$name] ERROR: deployment directory was not created: $DIST_ROOT/$bundle" >&2
            return 1
        fi
        echo "$LOG_PREFIX [$name] Deployed to $DIST_ROOT/$bundle"
    done
}

# heurist-mirador4 remains a standalone repo with its own deploy:heurist script.
build_and_deploy_mirador4() {
    local name="heurist-mirador4"
    local repo_dir="$HEURIST_ROOT/$name"

    echo "$LOG_PREFIX [$name] Installing locked dependencies..."
    (
        cd "$repo_dir"
        npm ci --no-audit --no-fund

        # Vite is intentionally project-local. Do not require/install a global Vite.
        if [[ -x node_modules/.bin/vite ]]; then
            echo "$LOG_PREFIX [$name] Vite: $(node_modules/.bin/vite --version)"
        fi

        if ! npm run | grep -qE '^[[:space:]]*deploy:heurist([[:space:]]|$)'; then
            echo "$LOG_PREFIX [$name] ERROR: package.json has no deploy:heurist script." >&2
            exit 1
        fi

        echo "$LOG_PREFIX [$name] Building and deploying..."
        HEURIST_CLIENT_DIST_ROOT="$DIST_ROOT" npm run deploy:heurist
    )

    if [[ ! -d "$DIST_ROOT/$name" ]]; then
        echo "$LOG_PREFIX [$name] ERROR: deployment directory was not created: $DIST_ROOT/$name" >&2
        return 1
    fi

    echo "$LOG_PREFIX [$name] Deployed to $DIST_ROOT/$name"
}

fix_permissions() {
    local -a source_repos=(
        "$HEURIST_ROOT/heurist-explorer"
        "$HEURIST_ROOT/heurist-mirador4"
    )

    if id "$OWNER" >/dev/null 2>&1 && getent group "$GROUP" >/dev/null 2>&1; then
        chown -R "$OWNER:$GROUP" -- "${source_repos[@]}"
    else
        echo "$LOG_PREFIX WARNING: owner/group $OWNER:$GROUP not found; ownership unchanged."
    fi

    chmod -R ug+rwX -- "${source_repos[@]}"
    find -P "${source_repos[@]}" -type d -exec chmod g+s {} +
}

require_command git
require_command node
require_command npm
require_command rsync
check_node_version
acquire_lock

script_dir=$(dirname -- "$(realpath -e -- "${BASH_SOURCE[0]}")")
permissions_script="$script_dir/../code_setup_and_monitor/setPermissions.sh"
if [[ ! -r "$permissions_script" ]]; then
    echo "$LOG_PREFIX ERROR: cannot read $permissions_script." >&2
    exit 1
fi

mkdir -p "$HEURIST_ROOT" "$DIST_ROOT"

ensure_repository "heurist-explorer" "$HEURIST_EXPLORER_REPO"
ensure_repository "heurist-mirador4" "$HEURIST_MIRADOR4_REPO"

build_and_deploy_explorer
build_and_deploy_mirador4

fix_permissions
/bin/bash "$permissions_script" "--bundles-only=$DIST_ROOT"

# Mirror deployed bundles after permissions are finalised in DIST_ROOT.
# rsync -a preserves the published bundle permissions in DIST_ROOT2.
echo "$LOG_PREFIX Copying deployed bundles to $DIST_ROOT2..."
mkdir -p "$DIST_ROOT2"
rsync -a "$DIST_ROOT/" "$DIST_ROOT2/"
find "$DIST_ROOT2" -type f -name "*.map" -delete

echo "$LOG_PREFIX Client-module build/deployment completed successfully."
exit 0
