#!/usr/bin/env bash
# Weekly restore test: restore the latest backup into a throwaway empty database,
# verify required tables, then drop it. Run as root from systemd.
set -Eeuo pipefail

ENV_FILE="${BACKUP_ENV_FILE:-/etc/evoting/backup.env}"
if [ -r "$ENV_FILE" ]; then
  set -a
  # shellcheck disable=SC1090
  . "$ENV_FILE"
  set +a
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export RESTORE_DB_NAME="${RESTORE_VERIFY_DB:-voting_restore}"
export RESTORE_DROP_AFTER=1
export RESTORE_DB_USER="${RESTORE_DB_USER:-root}"
export RESTORE_DB_HOST="${RESTORE_DB_HOST:-127.0.0.1}"
export RESTORE_DB_PORT="${RESTORE_DB_PORT:-3306}"

if ! "$SCRIPT_DIR/evoting-restore.sh"; then
  if [ -n "${RESTORE_HEALTHCHECK_URL:-}" ]; then
    curl -fsS -m 10 "${RESTORE_HEALTHCHECK_URL%/}/fail" >/dev/null 2>&1 || true
  fi
  exit 1
fi
if [ -n "${RESTORE_HEALTHCHECK_URL:-}" ]; then
  curl -fsS -m 10 "$RESTORE_HEALTHCHECK_URL" >/dev/null
fi
echo "Restore verification completed at $(date -u +%FT%TZ)"
