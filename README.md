# 🗳️ E-Voting System — Complete Setup Guide

A full-featured online voting system with **biometric fingerprint authentication** (WebAuthn) built in PHP + MySQL.

---

## 📁 Project Structure

```
evoting/
├── index.php                  ← Login page
├── register.html              ← Registration page
├── .htaccess                  ← Security rules
├── database.sql               ← Full DB schema (import this first!)
│
├── api/
│   ├── connect.php            ← DB connection + helpers
│   ├── login.php              ← Login handler
│   ├── register.php           ← Registration handler
│   ├── logout.php             ← Session destroy
│   ├── voter_info.php         ← Voter profile + elections API
│   ├── get_candidates.php     ← Candidates list API
│   ├── group_actions.php      ← Group admin API
│   └── webauthn/
│       ├── register_challenge.php  ← Step 1: Generate fingerprint reg challenge
│       ├── register_verify.php     ← Step 2: Verify & store fingerprint
│       ├── auth_challenge.php      ← Step 1: Generate vote auth challenge
│       └── auth_verify.php         ← Step 2: Verify fingerprint & cast vote
│
├── voter/
│   └── dashboard.php          ← Voter interface (vote + fingerprint setup)
│
├── group/
│   └── dashboard.php          ← Group admin interface (candidates + results)
│
└── uploads/                   ← User/candidate photos (auto-used)
```

---

## ⚡ Quick Setup (XAMPP / WAMP)

### Step 1 — Copy files
Place the entire `evoting/` folder in:
- **XAMPP**: `C:/xampp/htdocs/evoting/`
- **WAMP**:  `C:/wamp64/www/evoting/`

### Step 2 — Import database
1. Open **phpMyAdmin** → `http://localhost/phpmyadmin`
2. Click **Import** → choose `evoting/database.sql`
3. Click **Go**

### Step 3 — Configure DB (if needed)
Open `api/connect.php` and update:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');       // your MySQL password
define('DB_NAME', 'voting');
```

### Step 4 — Run
Open: **http://localhost/evoting/**

---

## 🗃️ Database Tables

| Table                  | Purpose                                    |
|------------------------|--------------------------------------------|
| `users`                | Voters & Group admins (with WebAuthn cols) |
| `groups`               | Political parties / groups                 |
| `elections`            | Election events with start/end times       |
| `candidates`           | Candidates registered per election         |
| `votes`                | Vote records (voter → candidate)           |
| `webauthn_challenges`  | Temporary challenge storage for WebAuthn   |

---

## 👆 Fingerprint (WebAuthn) — How It Works

The system uses the **W3C WebAuthn standard** (FIDO2), the same technology used by Google, GitHub, and banks.

### Registration Flow
1. Voter clicks **"Register Fingerprint"** on their dashboard
2. Server generates a random 32-byte challenge
3. Browser calls `navigator.credentials.create()` → device shows fingerprint prompt
4. Credential public key is sent to server and stored in `users.webauthn_pubkey`

### Voting Flow
1. Voter selects a candidate → clicks **"Vote with Fingerprint"**
2. Server generates a new authentication challenge
3. Browser calls `navigator.credentials.get()` → device shows fingerprint prompt
4. Server verifies credential ID matches, challenge matches, and vote is cast atomically

### Browser & Device Support
| Platform       | Support                          |
|----------------|----------------------------------|
| Windows 10/11  | ✅ Windows Hello (fingerprint/face/PIN) |
| macOS          | ✅ Touch ID                      |
| Android        | ✅ Fingerprint sensor            |
| iOS 16+        | ✅ Face ID / Touch ID            |

> ⚠️ **WebAuthn requires HTTPS in production!**  
> On localhost it works over HTTP for development.  
> For production, install an SSL certificate (Let's Encrypt is free).

---

## 🔒 Security Features

- **Passwords**: Hashed with `password_hash()` (bcrypt)
- **SQL Injection**: All queries use prepared statements (`mysqli_prepare`)
- **Replay attacks**: Sign counter checked + challenges deleted after use
- **Double voting**: Unique constraint on `(voter_id, election_id)` + `has_voted` flag
- **File uploads**: Extension whitelist + renamed files
- **Session security**: PHP sessions with role-based access control

---

## 👤 User Roles

### Voter (role = 1)
- Register → wait for admin approval
- Register fingerprint on dashboard
- Browse active elections & candidates
- Cast vote using fingerprint (one vote per election)

### Group Admin (role = 2)
- Register a group/party
- Add candidates to active elections
- View live results & vote counts

---

## 🔧 Admin Approval

Currently, user accounts start with `status = 0` (Pending).  
To approve a voter, run this SQL:
```sql
UPDATE users SET status = 1 WHERE mobile = '9876543210';
```
Or build an admin panel and add this query with a button.

---

## ➕ Adding Elections

Elections can be added via SQL:
```sql
INSERT INTO elections (title, description, start_time, end_time, status)
VALUES ('General Election 2025', 'National election', '2025-01-01 09:00:00', '2025-01-31 17:00:00', 1);
```
`status`: 0 = Upcoming, 1 = Active, 2 = Closed

---

## 🐛 Common Issues

| Problem | Solution |
|---------|----------|
| "Database connection failed" | Check `connect.php` credentials; ensure MySQL is running |
| Fingerprint prompt not appearing | Must be on HTTPS (or localhost); device needs biometric sensor |
| "No active elections" | Insert an election with `status = 1` into the `elections` table |
| Photo not uploading | Ensure `uploads/` folder exists and is writable (`chmod 755`) |
| Registration redirects with "some error" | Check MySQL error in `register.php`, usually duplicate mobile |

