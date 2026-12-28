#!/usr/bin/env bash
# Check HTTPS, headers, and private-file blocking on a deployed server.
# Usage: BASE_URL=https://vote.example.com bash deploy/verify.sh
set -uo pipefail

BASE_URL="${BASE_URL:-${1:-}}"
if [ -z "$BASE_URL" ]; then
  echo "Set BASE_URL, for example: BASE_URL=https://vote.example.com bash deploy/verify.sh" >&2
  exit 2
fi
BASE_URL="${BASE_URL%/}"
FAIL=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1" >&2; FAIL=1; }

check_private() {
  local path="$1" code
  code="$(curl -sS -o /dev/null -w '%{http_code}' "$BASE_URL$path" || echo 000)"
  case "$code" in
    403|404) pass "private path blocked: $path ($code)" ;;
    *) fail "private path is open: $path ($code)" ;;
  esac
}

HEALTH="$(curl -sS -m 15 -w '\n%{http_code}' "$BASE_URL/health.php" || true)"
H_CODE="$(printf '%s' "$HEALTH" | tail -n 1)"
H_BODY="$(printf '%s' "$HEALTH" | sed '$d')"
if [ "$H_CODE" = "200" ] && [ "$(printf '%s' "$H_BODY" | tr -d '\r\n')" = "ok" ]; then
  pass "HTTPS health check returns ok"
else
  fail "health check returned code=$H_CODE body=$H_BODY"
fi

HEADERS="$(curl -sS -D - -o /dev/null "$BASE_URL/index.php" || true)"
for h in 'strict-transport-security' 'x-content-type-options' 'x-frame-options' 'referrer-policy' 'content-security-policy'; do
  if printf '%s' "$HEADERS" | grep -qi "^$h:"; then pass "security header present: $h"; else fail "security header missing: $h"; fi
done

HTTP_CODE="$(curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' "http://${BASE_URL#https://}/" 2>/dev/null || true)"
if printf '%s' "$HTTP_CODE" | grep -q '^301 https://'; then pass "HTTP redirects to HTTPS"; else fail "HTTP does not redirect to HTTPS ($HTTP_CODE)"; fi

for path in \
  '/.env' '/.htaccess' '/config/config.php' '/src/bootstrap.php' '/vendor/autoload.php' \
  '/database.sql' '/database/migrations/2026_phase_deploy.sql' '/composer.json' '/composer.lock' \
  '/bin/admin_mfa.php' '/storage/logs/app.log' '/tests/' '/.git/config' \
  '/uploads/test.php' '/uploads/shell.phtml'; do
  check_private "$path"
done

if curl -sS -I "$BASE_URL/health.php" | grep -qi '^x-powered-by:'; then
  fail "X-Powered-By is exposed"
else
  pass "X-Powered-By is hidden"
fi

if [ "$FAIL" -ne 0 ]; then
  exit 1
fi
echo "All deployment checks passed."
