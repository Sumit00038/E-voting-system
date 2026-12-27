# E-Voting System

A PHP + MySQL online voting system with WebAuthn passkey (fingerprint, face or PIN) voting.

> **Status:** Phase 2 of a security upgrade is complete. This is **not yet production-ready**.
> Votes are still stored with the voter ID in the same row (ballot secrecy comes in Phase 5).
> Do not use this for public or government elections without independent security audits, legal review and certification.

---

## Project structure

```text
evoting/
├── index.php                 Login page
├── register.php              Registration page (Voter accounts only)
├── forgot_password.php       Password reset request
├── reset_password.php        Choose a new password (single-use link)
├── .env.example              Configuration template (copy to .env)
├── database.sql              Full schema for a fresh install
├── database/migrations/      SQL migrations for existing databases
├── composer.json / .lock     PHP dependencies (web-auth/webauthn-lib)
├── config/config.php         Loads .env settings
├── src/
│   ├── bootstrap.php         Config, session, security headers, error handling
│   ├── db.php                MySQL connection + query helper
│   ├── security.php          CSRF, auth guards, rate limits, session helpers
│   ├── upload.php            Secure image upload checks
│   ├── mailer.php            Mail sender (log driver for development)
│   └── webauthn.php          web-auth/webauthn-lib bridge + credential storage
├── api/
│   ├── login.php  register.php  logout.php
│   ├── voter_info.php  get_candidates.php  group_actions.php
│   ├── password_reset_request.php  password_reset_confirm.php
│   └── webauthn/
│       ├── register_challenge.php  register_verify.php
│       ├── auth_challenge.php      auth_verify.php
│       └── revoke.php
├── voter/dashboard.php       Voter interface
├── group/dashboard.php       Group admin interface
├── uploads/                  Public photos (PHP execution denied)
└── storage/                  Logs and development mail (not public)
```

---

## Setup (XAMPP / WAMP, local)

### 1. Place the files

Copy the `evoting/` folder into your web root (for example `C:/xampp/htdocs/evoting`).

### 2. Install dependencies

Composer is required. The project needs **PHP 8.4.1 or newer** (the lock file requires it) with the `openssl`, `json`, `mysqli`, `fileinfo` and `mbstring` extensions. Current XAMPP builds ship PHP 8.5, which works. Older XAMPP builds with PHP 8.1 or 8.2 are too old; update XAMPP or use a newer PHP.

```bash
cd evoting
composer install
```

### 3. Create the database

**Fresh install:** import `database.sql` in phpMyAdmin or with:

```bash
mysql -u root -p < database.sql
```

The script creates the database `voting`, all tables and one sample election.

**Existing database:** back up first, then run the Phase 2 migration:

```bash
mysqldump -u root -p voting > voting_backup.sql
mysql -u root -p voting < database/migrations/2026_phase2.sql
```

After the migration, users must set up their passkey again (old custom WebAuthn data is removed), and existing users have no email until an admin sets one:

```sql
UPDATE users SET email = 'user@example.com' WHERE mobile = '9876543210';
```

### 4. Configure `.env`

Copy `.env.example` to `.env` and set your values. For local XAMPP:

```env
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost/evoting
DB_HOST=127.0.0.1
DB_PORT=3306
DB_USER=root
DB_PASS=
DB_NAME=voting
MAIL_DRIVER=log
MAIL_FROM=no-reply@example.com
```

The `.env` file is blocked by `.htaccess` and excluded from git. In production place it **outside the web root** or keep the deny rule in place.

### 5. Approve a voter, create a group admin and create an election

There is no admin panel yet. Use SQL (phpMyAdmin → SQL tab, or `mysql`). If needed, run `USE voting;` first.

```sql
-- Approve a voter
UPDATE users SET status = 1 WHERE mobile = '9876543210';

-- Create a group admin account (password must be a bcrypt hash)
-- Generate hash: php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT), PHP_EOL;"
INSERT INTO users (name, mobile, email, password, role, status)
VALUES ('Party Admin', '9123456780', 'party@example.com', '<bcrypt-hash>', 2, 1);

-- Create an election
INSERT INTO elections (title, description, start_time, end_time, status)
VALUES ('General Election 2026', 'Description', '2026-01-01 09:00:00', '2026-01-31 17:00:00', 1);
```

`status`: 0 = Upcoming, 1 = Active, 2 = Closed. Voting is allowed only when `status = 1` and the current time is between `start_time` and `end_time`.

After the group admin logs in, they create their group on the Group Admin dashboard before adding candidates.

### 6. Run

Open `http://localhost/evoting/`. WebAuthn works on `http://localhost`; any other host needs HTTPS.

---

## Security features (Phase 2)

| Area | Implemented |
|---|---|
| Passwords | `password_hash()` (bcrypt), minimum 8 characters, max 72 bytes |
| Sessions | HttpOnly + SameSite=Lax cookies, `Secure` on HTTPS, strict mode, ID regenerated at login, idle (30 min) and absolute (8 h) timeout |
| Logout | POST with CSRF token |
| Sessions after password reset | All sessions signed out (`users.auth_version`) |
| CSRF | Token on every form and state-changing API call |
| Login rate limiting | 5 failed attempts per mobile/IP in 15 minutes → temporary lockout |
| Registration | Self-registration always creates a Voter (role 1). Group admins are created by SQL only |
| WebAuthn | Standards library `web-auth/webauthn-lib` 5.3: verifies signature, challenge, origin, RP ID hash, flags, counter. Single-use session challenges. Multiple credentials; replacement requires password; revocation endpoint |
| Password reset | Single-use hashed token, 30-minute expiry, generic responses, rate limited, sent by email |
| Uploads | Size limit, extension whitelist, real MIME (`finfo`), `getimagesize`, random file name, uploads folder cannot run PHP |
| SQL | Prepared statements everywhere (`mysqli` with exceptions) |
| XSS | Output escaping on pages, DOM `textContent` for messages, JS escaping fixed |
| Headers | CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS on HTTPS |
| Errors | Internal errors logged to `storage/logs/`, generic messages shown to users |
| Results | Vote counts hidden while an election is open; results appear after the election closes |

---

## Password reset email

Users have an `email` field now. With `MAIL_DRIVER=log`, reset links go to `storage/mail/mail.log` (development only). For real users, configure `MAIL_DRIVER=mail` and a working SMTP relay on the server (Phase 10), or an SMS/email provider later.

---

## Development rules and limits

- **Ballot secrecy is not implemented yet.** The `votes` table still links voter to candidate. This is planned for Phase 5.
- **No admin panel yet.** User approval, group admin creation and election creation are manual SQL (planned for Phase 4).
- **Results during an active election are hidden.** Group admins see results only after the election closes.
- `composer install` and the migration must be run before the updated code works.
- Test before deploying. Run `php -l` on changed files and test the flows in a browser.

---

## Common issues

| Problem | Solution |
|---|---|
| "Database connection failed" / "Service temporarily unavailable" | Check `.env` DB values and that MySQL is running |
| Composer fails with "requires php >=8.4.1" | Use PHP 8.4.1 or newer (current XAMPP ships PHP 8.5) |
| "Invalid or missing security token" | Refresh the page (session expired or old tab) |
| Passkey prompt not showing | Use HTTPS (or localhost), a modern browser and a device with passkey support (fingerprint, face or PIN) |
| "No passkey set up" | Set up your passkey again after the Phase 2 migration |
| "Passkey setup failed" | Check `storage/logs/app.log`; ensure `vendor/` is installed and `APP_URL` matches the site address |
| Password reset mail not received | With `MAIL_DRIVER=log`, open `storage/mail/mail.log`; for real delivery configure mail/SMTP |
| Photo not uploading | Check `uploads/` is writable, file is JPG/PNG/GIF under 2 MB |
