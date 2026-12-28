# Test suite

One command runs PHPUnit and the Playwright browser tests:

```bash
bash tests/test-all.sh
```

The script:

- uses only a database whose name ends in `_test` (default `voting_test`) and refuses any other name;
- creates the test database from `evoting/database.sql` and loads test fixtures on each run;
- starts the app with the PHP built-in server on port 8091;
- runs PHPUnit tests (CSRF, role access, ballot secrecy schema and logs);
- runs Playwright tests with a Chromium virtual authenticator for passkeys.

## Requirements

- PHP 8.4.1 or newer with `mysqli`, `openssl`, `curl`, `mbstring`, `fileinfo` and `sodium`.
- Composer dependencies installed in `evoting/` (`composer install`).
- Node.js 20 and `npm ci` in `tests/`, plus `npx playwright install chromium`.
- PHPUnit 11 phar at `tests/tools/phpunit.phar` (download `phpunit-11.phar` there).
- A MySQL/MariaDB test server, configured with environment variables or a local `.env.test` file.

Local `.env.test` example (port 3307 keeps the real database on 3306 untouched):

```dotenv
TEST_DB_HOST=127.0.0.1
TEST_DB_PORT=3307
TEST_DB_USER=root
TEST_DB_PASS=
TEST_DB_NAME=voting_test
```

When `TEST_DB_PORT=3307` and no server is listening there, the script starts a
private MariaDB instance with data under `tests/runtime/mysql-data` (on Windows
with XAMPP). The real database is never used.

## GitHub Actions

`.github/workflows/tests.yml` runs the same command on every pull request with
a MySQL 8 service, PHP 8.4, Node.js 20 and Playwright Chromium.
