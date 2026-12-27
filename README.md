# 🗳️ E-Voting System — Setup Guide

A PHP + MySQL online voting system with WebAuthn (fingerprint / passkey) voting.

> **Status:** Phase 2 of a security upgrade is complete. This is **not yet production-ready**.
> Do not use it for public or government elections without independent security audits, legal review and certification.

---

## 📁 Project Structure

```text
evoting/
├── index.php                  ← Login page
├── register.php               ← Registration page (Voter accounts only)
├── forgot_password.php        ← Password reset request
├── reset_password.php         ← Choose a new password (single-use link)
├── .env.example               ← Configuration template (copy to .env)
├── .htaccess                  ← Security rules
├── database.sql               ← Full DB schema for a fresh install
├── database/migrations/       ← SQL migrations for existing databases
├── composer.json / .lock      ← PHP dependencies (web-auth/webauthn-lib)
├── config/config.php          ← Loads .env settings
├── src/
│   ├── bootstrap.php          ← Config, session, security headers, error handling
│   ├── db.php                 ← MySQL connection + query helper
│   ├── security.php           ← CSRF, auth guards, rate limits, session helpers
│   ├── upload.php             ← Secure image upload checks
│   ├── mailer.php             ← Mail sender (log driver for development)
│   └── webauthn.php           ← web-auth/webauthn-lib bridge + credential storage
├── api/
│   ├── login.php  register.php  logout.php
│   ├── voter_info.php  get_candidates.php  group_actions.php
│   ├── password_reset_request.php  password_reset_confirm.php
│   └── webauthn/
│       ├── register_challenge.php  register_verify.php
│       ├── auth_challenge.php      auth_verify.php
│       └── revoke.php
├── voter/dashboard.php        ← Voter interface (vote + fingerprint setup)
├── group/dashboard.php        ← Group admin interface (group, candidates, results)
├── uploads/                   ← Public photos (PHP execution denied)
└── storage/                   ← Logs and development mail (not public)
```

---

## ⚡ Setup (XAMPP / WAMP, local)

### Requirements

- **PHP 8.4.1 or newer** with the `openssl`, `json`, `mysqli`, `fileinfo` and `mbstring` extensions.
  Current XAMPP builds ship PHP 8.5, which works. Older XAMPP builds with PHP 8.1 or 8.2 are **too old**; update XAMPP or install a newer PHP.
- **Composer** (https://getcomposer.org/download/)
- **MySQL 8** or **MariaDB** (XAMPP includes MariaDB)
- A modern browser with WebAuthn support (for fingerprint / passkey login)

### 1. Place the files

Copy the `evoting/` folder into your web root:

- **XAMPP:** `C:/xampp/htdocs/evoting/`
- **WAMP:**  `C:/wamp64/www/evoting/`

### 2. Install dependencies

```bash
cd evoting
composer install
```

### 3. Create the database

**Fresh install:** import `database.sql` in phpMyAdmin (http://localhost/phpmyadmin → Import → choose `evoting/database.sql` → Go), or with the command line:

```bash
mysql -u root -p < database.sql
```

This creates the database `voting` and all tables, and adds one sample election.

**Existing database:** back up first, then run the Phase 2 migration:

```bash
mysqldump -u root -p voting > voting_backup.sql
mysql -u root -p voting < database/migrations/2026_phase2.sql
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

The `.env` file is blocked by `.htaccess` and excluded from git. Keep it out of commits.

### 5. Approve a voter, create a group admin and create an election

There is no admin panel yet. Use SQL (phpMyAdmin → SQL tab, or `mysql`). The `voting` database is selected automatically by the import; if not, run `USE voting;` first.

**Approve a voter** (new accounts start with `status = 0`):

```sql
UPDATE users SET status = 1 WHERE mobile = '9876543210';
```

**Create a group admin account** (role 2). The password must be a bcrypt hash. Generate it with:

```bash
php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT), PHP_EOL;"
```

Then run the SQL (replace `<bcrypt-hash>` with the output):

```sql
INSERT INTO users (name, mobile, email, password, role, status)
VALUES ('Party Admin', '9123456780', 'party@example.com', '<bcrypt-hash>', 2, 1);
```

**Create an election:**

```sql
INSERT INTO elections (title, description, start_time, end_time, status)
VALUES ('General Election 2026', 'Description', '2026-01-01 09:00:00', '2026-01-31 17:00:00', 1);
```

`status`: `0` = Upcoming, `1` = Active, `2` = Closed. Voting is allowed only when `status = 1` and the current time is between `start_time` and `end_time`.

After the group admin logs in, they create their group on the Group Admin dashboard before adding candidates.

### 6. Run

Open: **http://localhost/evoting/**

WebAuthn works on `http://localhost` for development. Any other host needs HTTPS.

---

## 🗃️ Database Tables

| Table                  | Purpose                                            |
|------------------------|----------------------------------------------------|
| `users`                | Voters & group admins (role 1 = Voter, 2 = Group Admin) |
| `groups`               | Political parties / groups                         |
| `elections`            | Election events with start/end times               |
| `candidates`           | Candidates registered per election                 |
| `votes`                | Vote records (voter → candidate)                   |
| `webauthn_credentials` | Registered fingerprints / passkeys                 |
| `login_attempts`       | Failed login attempts (brute-force protection)     |
| `rate_limits`          | Fixed-window rate limit counters                   |
| `password_resets`      | Hashed single-use password reset tokens            |

---

## 👤 User Roles

### Voter (role = 1)
- Register → wait for admin approval
- Register a fingerprint / passkey on the dashboard
- Browse active elections and candidates
- Cast one vote per election using fingerprint / passkey

### Group Admin (role = 2)
- Created by SQL only
- Create or edit their group / party on the dashboard
- Add candidates to elections that have not started yet
- View results after an election closes

---

## 👆 Fingerprint (WebAuthn)

The system uses the standards library `web-auth/webauthn-lib` (FIDO2 / WebAuthn).

- Windows 10/11 with Windows Hello, macOS with Touch ID, Android with fingerprint, iOS 16+ with Face ID / Touch ID.
- A fingerprint prompt needs HTTPS (or `http://localhost` during development) and a device with a platform authenticator.

---

## 🐛 Common Issues

| Problem | Solution |
|---------|----------|
| "Database connection failed" / "Service temporarily unavailable" | Check `.env` DB values and ensure MySQL is running |
| Composer fails with "requires php >=8.4.1" | Use PHP 8.4.1 or newer (current XAMPP ships PHP 8.5) |
| "Invalid or missing security token" | Refresh the page (session expired or old tab) |
| Fingerprint prompt not showing | Use HTTPS (or `localhost`), a modern browser and a device with a platform authenticator |
| "No active elections" | Add an election with `status = 1` and a start/end time that includes now |
| Password reset mail not received | With `MAIL_DRIVER=log`, open `storage/mail/mail.log` |
| Photo not uploading | Check `uploads/` is writable, file is JPG/PNG/GIF under 2 MB |

See `evoting/README.md` for the full security notes and development limits.
