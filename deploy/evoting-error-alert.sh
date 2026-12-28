#!/usr/bin/env bash
# Send recent server error log lines to a private alert webhook.
# Runs every 5 minutes. Test safely with: ALERT_DRY_RUN=1 /usr/local/sbin/evoting-error-alert.sh
set -Eeuo pipefail

ENV_FILE="${ALERT_ENV_FILE:-/etc/evoting/alert.env}"
if [ -r "$ENV_FILE" ]; then
  set -a
  # shellcheck disable=SC1090
  . "$ENV_FILE"
  set +a
fi

SINCE="${ALERT_SINCE:-15 minutes ago}"
PHP_BIN="${PHP_BIN:-php}"

TEXT="$(journalctl -u nginx -u php8.4-fpm -u evoting-backup --priority=err --since "$SINCE" --no-pager -q 2>/dev/null || true)"
if [ -z "$TEXT" ]; then
  exit 0
fi
if [ "${ALERT_DRY_RUN:-0}" = "1" ]; then
  printf '%s\n' "$TEXT"
  exit 0
fi
: "${ALERT_WEBHOOK_URL:?ALERT_WEBHOOK_URL is required unless ALERT_DRY_RUN=1}"

# Keep only the last 3500 characters, then JSON-encode with PHP.
BODY="$(printf '%s' "$TEXT" | tail -c 3500 | "$PHP_BIN" -r 'echo json_encode(["text" => "E-voting server error:\n" . stream_get_contents(STDIN)], JSON_UNESCAPED_SLASHES);')"
curl -fsS -m 15 -H 'Content-Type: application/json' --data "$BODY" "$ALERT_WEBHOOK_URL" >/dev/null
