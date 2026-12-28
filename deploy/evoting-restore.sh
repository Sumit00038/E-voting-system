#!/usr/bin/env bash
# Restore the newest database dump from restic into an empty database.
# Local testing: set BACKUP_DUMP_FILE to a .sql or .sql.gz dump instead of restic.
set -Eeuo pipefail

ENV_FILE="${BACKUP_ENV_FILE:-/etc/evoting/backup.env}"
if [ -r "$ENV_FILE" ]; then
  set -a
  # shellcheck disable=SC1090
  . "$ENV_FILE"
  set +a
fi

TARGET="${RESTORE_DB_NAME:?Set RESTORE_DB_NAME to the empty target database name}"
if ! [[ "$TARGET" =~ ^[A-Za-z0-9_]+$ ]]; then
  echo "Invalid RESTORE_DB_NAME." >&2
  exit 2
fi
if [ "$TARGET" = "voting" ] && [ "${ALLOW_PRODUCTION_RESTORE:-}" != "yes" ]; then
  echo "Refusing to restore into the production database 'voting' without ALLOW_PRODUCTION_RESTORE=yes." >&2
  exit 2
fi

MYSQL_BIN="${MYSQL_BIN:-mysql}"
RESTIC_BIN="${RESTIC_BIN:-restic}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
umask 077

MYCNF="$TMP/restore.cnf"
cat > "$MYCNF" <<EOF
[client]
host=${RESTORE_DB_HOST:-127.0.0.1}
port=${RESTORE_DB_PORT:-3306}
user=${RESTORE_DB_USER:-root}
password=${RESTORE_DB_PASS:-}
EOF
chmod 600 "$MYCNF"

if [ -n "${BACKUP_DUMP_FILE:-}" ]; then
  DUMP="$BACKUP_DUMP_FILE"
else
  : "${RESTIC_REPOSITORY:?RESTIC_REPOSITORY is required when BACKUP_DUMP_FILE is not set}"
  : "${RESTIC_PASSWORD:?RESTIC_PASSWORD is required when BACKUP_DUMP_FILE is not set}"
  DUMP_PATH="$("$RESTIC_BIN" ls latest | grep '/backup/db\.sql\.gz$' | tail -n 1 || true)"
  if [ -z "$DUMP_PATH" ]; then
    echo "No /backup/db.sql.gz file in the latest restic snapshot." >&2
    exit 2
  fi
  DUMP="$TMP/db.sql.gz"
  "$RESTIC_BIN" dump latest "$DUMP_PATH" > "$DUMP"
fi
if [ ! -f "$DUMP" ]; then
  echo "Dump file not found: $DUMP" >&2
  exit 2
fi

EXISTS="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='${TARGET}'")"
if [ "$EXISTS" = "0" ]; then
  "$MYSQL_BIN" --defaults-extra-file="$MYCNF" -e "CREATE DATABASE \`${TARGET}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
fi
TABLES="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${TARGET}'")"
if [ "$TABLES" != "0" ]; then
  echo "Refusing: target database '${TARGET}' is not empty (${TABLES} tables). Use a new empty database." >&2
  exit 2
fi

case "$DUMP" in
  *.gz) gunzip -c "$DUMP" | "$MYSQL_BIN" --defaults-extra-file="$MYCNF" "$TARGET" ;;
  *) "$MYSQL_BIN" --defaults-extra-file="$MYCNF" "$TARGET" < "$DUMP" ;;
esac

TABLES_AFTER="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${TARGET}'")"
REQUIRED="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${TARGET}' AND table_name IN ('users','elections','candidates','votes','admin_mfa','admin_recovery_codes')")"
if [ "$REQUIRED" != "6" ]; then
  echo "Restore verification failed: required tables are missing in '${TARGET}'." >&2
  exit 1
fi
USERS="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM \`${TARGET}\`.users")"
ELECTIONS="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM \`${TARGET}\`.elections")"
CANDIDATES="$("$MYSQL_BIN" --defaults-extra-file="$MYCNF" -N -B -e "SELECT COUNT(*) FROM \`${TARGET}\`.candidates")"
echo "Restored ${TARGET}: tables=${TABLES_AFTER} users=${USERS} elections=${ELECTIONS} candidates=${CANDIDATES}"

if [ "${RESTORE_DROP_AFTER:-0}" = "1" ]; then
  "$MYSQL_BIN" --defaults-extra-file="$MYCNF" -e "DROP DATABASE \`${TARGET}\`"
  echo "Dropped verification database ${TARGET}."
fi
