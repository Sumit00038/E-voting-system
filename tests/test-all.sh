#!/usr/bin/env bash
# One command: bash tests/test-all.sh
# Recreates a separate *_test database, starts the app on a test port,
# runs PHPUnit, then runs Playwright with a virtual passkey authenticator.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
TESTS="$ROOT/tests"
RUNTIME="$TESTS/runtime"
mkdir -p "$RUNTIME"

PHP_BIN="${PHP_BIN:-}"
if [ -z "$PHP_BIN" ]; then
  if command -v php >/dev/null 2>&1; then
    PHP_BIN="$(command -v php)"
  elif [ -x /c/xampp/php/php.exe ]; then
    PHP_BIN=/c/xampp/php/php.exe
  elif [ -x /c/wamp64/bin/php/php8.4.1/php.exe ]; then
    PHP_BIN=/c/wamp64/bin/php/php8.4.1/php.exe
  else
    echo "PHP not found. Set PHP_BIN to your PHP 8.4+ executable." >&2
    exit 2
  fi
fi

# Load local test settings without overriding environment variables (CI sets them).
if [ -f "$ROOT/.env.test" ]; then
  while IFS='=' read -r key value || [ -n "$key" ]; do
    key="$(echo "$key" | tr -d '\r' | sed 's/^ *//;s/ *$//')"
    [ -z "$key" ] && continue
    case "$key" in \#*) continue ;; esac
    value="$(echo "$value" | tr -d '\r' | sed 's/^ *//;s/ *$//')"
    if [ -z "${!key+x}" ]; then
      export "$key=$value"
    fi
  done < "$ROOT/.env.test"
fi

export TEST_DB_HOST="${TEST_DB_HOST:-127.0.0.1}"
export TEST_DB_PORT="${TEST_DB_PORT:-3306}"
export TEST_DB_USER="${TEST_DB_USER:-root}"
export TEST_DB_PASS="${TEST_DB_PASS:-}"
export TEST_DB_NAME="${TEST_DB_NAME:-voting_test}"
export TEST_APP_PORT="${TEST_APP_PORT:-8091}"
export TEST_BASE_URL="${TEST_BASE_URL:-http://localhost:$TEST_APP_PORT}"
export APP_ENV=testing
export APP_DEBUG=true
export APP_URL="$TEST_BASE_URL"
export DB_HOST="$TEST_DB_HOST"
export DB_PORT="$TEST_DB_PORT"
export DB_USER="$TEST_DB_USER"
export DB_PASS="$TEST_DB_PASS"
export DB_NAME="$TEST_DB_NAME"
export MAIL_DRIVER=log
case "$(uname -s 2>/dev/null || echo unknown)" in
  MINGW*|MSYS*|CYGWIN*) unset PHP_CLI_SERVER_WORKERS ;;
  *) export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}" ;;
esac

if [ "${TEST_DB_NAME%_test}" = "$TEST_DB_NAME" ] || [ "$TEST_DB_NAME" = "voting" ]; then
  echo "Refusing to run: TEST_DB_NAME must end with _test (got '$TEST_DB_NAME')." >&2
  exit 2
fi

db_ready() {
  "$PHP_BIN" -r '$m=@new mysqli(getenv("TEST_DB_HOST"),getenv("TEST_DB_USER"),getenv("TEST_DB_PASS"),"",(int)getenv("TEST_DB_PORT")); exit($m && !$m->connect_errno ? 0 : 1);' >/dev/null 2>&1
}

MYSQLD_PID=""
SERVER_PID=""
cleanup() {
  if [ -n "$SERVER_PID" ]; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  if [ -n "$MYSQLD_PID" ]; then
    kill "$MYSQLD_PID" 2>/dev/null || true
    wait "$MYSQLD_PID" 2>/dev/null || true
  fi
}
trap cleanup EXIT

# Local convenience: start a private MariaDB instance on port 3307 with its own
# data folder under tests/runtime, so the real database server is never used.
if ! db_ready && [ "$TEST_DB_PORT" = "3307" ]; then
  MYSQLD_BIN="${MYSQLD_BIN:-}"
  INSTALL_DB_BIN="${INSTALL_DB_BIN:-}"
  if [ -z "$MYSQLD_BIN" ]; then
    for c in /c/xampp/mysql/bin/mysqld.exe /usr/sbin/mysqld /usr/sbin/mariadbd /usr/bin/mysqld; do
      if [ -x "$c" ]; then MYSQLD_BIN="$c"; break; fi
    done
  fi
  if [ -z "$INSTALL_DB_BIN" ]; then
    for c in /c/xampp/mysql/bin/mysql_install_db.exe /usr/bin/mariadb-install-db /usr/bin/mysql_install_db; do
      if [ -x "$c" ]; then INSTALL_DB_BIN="$c"; break; fi
    done
  fi
  DATA_DIR="$RUNTIME/mysql-data"
  if [ -n "$MYSQLD_BIN" ] && [ -n "$INSTALL_DB_BIN" ]; then
    if [ ! -d "$DATA_DIR/mysql" ]; then
      mkdir -p "$DATA_DIR"
      echo "Initializing private test database in tests/runtime/mysql-data ..."
      WIN_DATA="$(cd "$DATA_DIR" && pwd -W 2>/dev/null || echo "$DATA_DIR")"
      "$INSTALL_DB_BIN" --datadir="$WIN_DATA" --port=3307 --silent >/dev/null 2>&1 || true
    fi
    echo "Starting private test database on 127.0.0.1:3307 ..."
    "$MYSQLD_BIN" --datadir="$DATA_DIR" --port=3307 --bind-address=127.0.0.1 > "$RUNTIME/mysql.log" 2>&1 &
    MYSQLD_PID=$!
    for _ in $(seq 1 80); do
      if db_ready; then break; fi
      sleep 0.25
    done
  fi
fi

if ! db_ready; then
  echo "Cannot connect to the test database at $TEST_DB_HOST:$TEST_DB_PORT as $TEST_DB_USER." >&2
  echo "Start a MySQL/MariaDB test server or set TEST_DB_* (and TEST_DB_NAME must end with _test)." >&2
  exit 2
fi

echo "Using test database $TEST_DB_NAME on $TEST_DB_HOST:$TEST_DB_PORT"
reset_test_db() {
  "$PHP_BIN" -r 'require "tests/support/DbFixtures.php"; TestDatabase::reset(); TestDatabase::seed(); echo "Test database ready: " . TestDatabase::config()["name"] . "\n";'
}
reset_test_db || exit 2

"$PHP_BIN" -S "localhost:$TEST_APP_PORT" -t "$ROOT/evoting" > "$RUNTIME/server.log" 2>&1 &
SERVER_PID=$!

port_open() {
  "$PHP_BIN" -r '$fp=@fsockopen("localhost",(int)getenv("TEST_APP_PORT"),$e,$s,0.25); if($fp){fclose($fp); exit(0);} exit(1);' >/dev/null 2>&1
}
READY=0
for _ in $(seq 1 80); do
  if port_open; then READY=1; break; fi
  sleep 0.15
done
if [ "$READY" != "1" ]; then
  echo "Test server did not start on port $TEST_APP_PORT." >&2
  tail -20 "$RUNTIME/server.log" >&2 || true
  exit 2
fi
echo "Test server: $TEST_BASE_URL"

PHPUNIT="$TESTS/tools/phpunit.phar"
if [ ! -f "$PHPUNIT" ]; then
  echo "PHPUnit phar not found at tests/tools/phpunit.phar. Download phpunit-11.phar there." >&2
  exit 2
fi

echo
echo "=== PHPUnit ==="
"$PHP_BIN" "$PHPUNIT" -c "$TESTS/config.xml" --colors=never
PHPUNIT_CODE=$?

reset_test_db >/dev/null || exit 2

echo
echo "=== Playwright ==="
PLAYWRIGHT_CLI="$TESTS/node_modules/@playwright/test/cli.js"
if [ ! -f "$PLAYWRIGHT_CLI" ]; then
  echo "Playwright is not installed. Run: npm install --prefix tests && npx --prefix tests playwright install chromium" >&2
  PLAYWRIGHT_CODE=2
else
  (cd "$TESTS" && node "$PLAYWRIGHT_CLI" test --config "$TESTS/playwright.config.js")
  PLAYWRIGHT_CODE=$?
fi

echo
echo "=== Summary ==="
echo "PHPUnit exit code: $PHPUNIT_CODE"
echo "Playwright exit code: $PLAYWRIGHT_CODE"
if [ "$PHPUNIT_CODE" -eq 0 ] && [ "$PLAYWRIGHT_CODE" -eq 0 ]; then
  exit 0
fi
exit 1
