#!/usr/bin/env bash

# Update h7-alpha to the latest state of h7dev.
# Routine output is written to LOG_FILE. Cron receives output only on failure,
# so MAILTO sends mail only when the run is unsuccessful.

set -Eeuo pipefail

REPO_DIR="/var/www/html/HEURIST/h7-alpha"
LOG_FILE="/var/log/heurist_sync.log"
LOG_PREFIX="[heurist-sync]"
OWNER="osmakov"
GROUP="heurist"
REMOTE="upstream"
BRANCH="h7dev"

RUN_LOG="$(mktemp /tmp/heurist-sync.XXXXXX.log)"
HAD_ERRORS=0
TEE_PID=""

# Preserve the original stdout/stderr for the short cron failure message.
exec 3>&1 4>&2

cleanup_and_report() {
  local exit_code=$?

  # A non-fatal stage may mark the run as unsuccessful without immediately
  # aborting the remaining cleanup/permission stages.
  if (( HAD_ERRORS != 0 && exit_code == 0 )); then
    exit_code=1
  fi

  # Close the logging pipe and wait until tee has flushed this run's output.
  exec 1>&- 2>&-
  if [[ -n "$TEE_PID" ]]; then
    wait "$TEE_PID" 2>/dev/null || true
  fi

  if (( exit_code != 0 )); then
    {
      echo "$LOG_PREFIX ERROR: repository synchronisation failed (exit code $exit_code)."
      echo "$LOG_PREFIX Full log: $LOG_FILE"
      echo "$LOG_PREFIX Last 30 lines from this run:"
      tail -n 30 "$RUN_LOG"
    } >&3
  fi

  rm -f "$RUN_LOG"
  trap - EXIT
  exit "$exit_code"
}
trap cleanup_and_report EXIT

# Write normal output to both the persistent log and this run's temporary log,
# but not to cron stdout.
mkdir -p "$(dirname "$LOG_FILE")"
exec > >(tee -a "$RUN_LOG" >> "$LOG_FILE") 2>&1
TEE_PID=$!

echo
printf '%s %s\n' "$LOG_PREFIX" "$(date '+%Y-%m-%d %H:%M:%S %Z') Starting sync..."

build_heurist_js_bundle() {
  local repo_dir="$1"

  echo "$LOG_PREFIX [JS] Building Heurist JavaScript bundle..."

  if [[ ! -f "$repo_dir/package.json" ]]; then
    echo "$LOG_PREFIX [JS] ERROR: package.json not found in $repo_dir" >&2
    return 1
  fi

  if [[ ! -f "$repo_dir/server_management/server_synchronisation/code_synchronisation/build-terser.mjs" ]]; then
    echo "$LOG_PREFIX [JS] ERROR: server_management/server_synchronisation/code_synchronisation/build-terser.mjs not found in $repo_dir" >&2
    return 1
  fi

  if ! command -v npm >/dev/null 2>&1; then
    echo "$LOG_PREFIX [JS] ERROR: npm is not installed." >&2
    return 1
  fi

  cd "$repo_dir"

  if [[ -f package-lock.json ]]; then
    npm ci --no-audit --no-fund
  else
    npm install --no-audit --no-fund
  fi

  npm run build:js
  echo "$LOG_PREFIX [JS] JavaScript bundle built."
}

if [[ ! -d "$REPO_DIR/.git" ]]; then
  echo "$LOG_PREFIX ERROR: $REPO_DIR is not a git repository" >&2
  exit 1
fi

cd "$REPO_DIR"

git checkout "$BRANCH"

echo "$LOG_PREFIX Fetching from $REMOTE ($BRANCH)..."
git fetch --prune "$REMOTE"

echo "$LOG_PREFIX Resetting to $REMOTE/$BRANCH..."
git reset --hard "$REMOTE/$BRANCH"

echo "$LOG_PREFIX [GIT] Done."

if ! build_heurist_js_bundle "$REPO_DIR"; then
  echo "$LOG_PREFIX [JS] ERROR: bundle build failed; continuing with permissions." >&2
  HAD_ERRORS=1
fi

echo "$LOG_PREFIX [OWNERSHIP] Fixing ownership to $OWNER:$GROUP and permissions..."

chown -R "$OWNER:$GROUP" "$REPO_DIR"
chmod -R ug+rwX "$REPO_DIR"
find "$REPO_DIR" -type d -exec chmod g+s {} +
chmod ug+x "$REPO_DIR/copy_distribution_files.sh"
chmod -R a+rX "$REPO_DIR/hclient/bundles" 2>/dev/null || true

echo "$LOG_PREFIX [PERMISSIONS] Ownership and permissions fixed."

if (( HAD_ERRORS != 0 )); then
  echo "$LOG_PREFIX Completed with errors." >&2
  exit 1
fi

# Record the exact code version deployed by this successful synchronisation.
# Write atomically so the application never reads a partially written JSON file.
if ! command -v python3 >/dev/null 2>&1; then
  echo "$LOG_PREFIX ERROR: python3 is required to write syncInfo.json." >&2
  exit 1
fi

SYNC_COMMIT="$(git rev-parse HEAD)"
SYNC_TITLE="$(git log -1 --format=%s)"
SYNC_BRANCH="$(git branch --show-current)"
SYNC_TIMESTAMP="$(date --iso-8601=seconds)"
SYNC_INFO_FILE="$REPO_DIR/syncInfo.json"
SYNC_INFO_TMP="$(mktemp "$REPO_DIR/.syncInfo.json.XXXXXX")"

if ! python3 - "$SYNC_INFO_TMP" "$SYNC_TIMESTAMP" "$SYNC_BRANCH" "$SYNC_COMMIT" "$SYNC_TITLE" <<'PY'
import json
import os
import sys

path, synced_at, branch, reference, title = sys.argv[1:]
data = {
    "synced_at": synced_at,
    "branch": branch,
    "change_reference": reference,
    "change_title": title,
}
with open(path, "w", encoding="utf-8") as output:
    json.dump(data, output, ensure_ascii=False, indent=2)
    output.write("\\n")
os.chmod(path, 0o664)
PY
then
  rm -f "$SYNC_INFO_TMP"
  echo "$LOG_PREFIX ERROR: unable to write syncInfo.json." >&2
  exit 1
fi

mv -f "$SYNC_INFO_TMP" "$SYNC_INFO_FILE"
chown "$OWNER:$GROUP" "$SYNC_INFO_FILE"
chmod 664 "$SYNC_INFO_FILE"

echo "$LOG_PREFIX Wrote deployment metadata to $SYNC_INFO_FILE."
echo "$LOG_PREFIX Sync completed successfully."
exit 0
