#!/usr/bin/env bash
# Daily encrypted off-site backup: MariaDB dump, app .env, and uploads via restic + B2.
# Install as /usr/local/sbin/evoting-backup.sh (root, mode 700).
set -Eeuo pipefail

ENV_FILE="${BACKUP_ENV_FILE:-/etc/evoting/backup.env}"
if [ -r "$ENV_FILE" ]; then
  set -a
  # shellcheck disable=SC1090
  . "$ENV_FILE"
  set +a
fi

: "${RESTIC_REPOSITORY:?RESTIC_REPOSITORY is required}"
: "${RESTIC_PASSWORD:?RESTIC_PASSWORD is required}"
: "${DB_NAME:?DB_NAME is required}"
: "${DB_BACKUP_USER:?DB_BACKUP_USER is required}"

APP_DIR="${APP_DIR:-/var/www/evoting}"
MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"
RESTIC_BIN="${RESTIC_BIN:-restic}"
HEALTHCHECK_PING_URL="${HEALTHCHECK_PING_URL:-}"

TMP="$(mktemp -d)"
cleanup() {
  status=$?
  if [ "$status" -ne 0 ] && [ -n "$HEALTHCHECK_PING_URL" ]; then
    curl -fsS -m 10 "${HEALTHCHECK_PING_URL%/}/fail" >/dev/null 2>&1 || true
  fi
  rm -rf "$TMP"
}
trap cleanup EXIT
umask 077
mkdir -p "$TMP/backup"

MYCNF="$TMP/my.cnf"
cat > "$MYCNF" <<EOF
[client]
host=${DB_HOST:-127.0.0.1}
port=${DB_PORT:-3306}
user=${DB_BACKUP_USER}
password=${DB_BACKUP_PASS:-}
EOF
chmod 600 "$MYCNF"

# No --databases: the dump must not contain CREATE DATABASE or USE statements.
"$MYSQLDUMP_BIN" --defaults-extra-file="$MYCNF" \
  --single-transaction --quick --no-tablespaces --triggers --events \
  --hex-blob "$DB_NAME" | gzip -9 > "$TMP/backup/db.sql.gz"
chmod 600 "$TMP/backup/db.sql.gz"

PATHS=("$TMP/backup")
if [ -f "$APP_DIR/.env" ]; then
  PATHS+=("$APP_DIR/.env")
fi
if [ -d "$APP_DIR/uploads" ]; then
  PATHS+=("$APP_DIR/uploads")
fi

"$RESTIC_BIN" backup --tag evoting --tag db "${PATHS[@]}"
"$RESTIC_BIN" forget --tag evoting --keep-daily 7 --keep-weekly 4 --keep-monthly 6 --prune
"$RESTIC_BIN" check --tag evoting --read-data-subset=5%

if [ -n "$HEALTHCHECK_PING_URL" ]; then
  curl -fsS -m 10 "$HEALTHCHECK_PING_URL" >/dev/null
fi
echo "Backup completed at $(date -u +%FT%TZ)"
