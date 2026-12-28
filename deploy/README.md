# Deployment guide — single small Linux VM with HTTPS

This guide deploys the `evoting/` PHP application on one small Linux VM (Ubuntu 24.04 LTS or Debian 12) with Nginx, PHP 8.4.1+, MariaDB, Let's Encrypt HTTPS, a private database, encrypted off-site backups, restore checks, uptime checks, and error alerts.

Do **not** put real secrets in git or in chat. Replace `vote.example.com`, emails, bucket names, and generated passwords on the server only.

## Current gaps in the application (read before claiming completion)

- **Ballot secrecy is not implemented in the schema.** `votes(voter_id, candidate_id)` and `candidates.vote_count` still link a voter to a choice. The automated test `SecrecyTest::testTablesWrittenByTheAppDoNotLinkVoterToChoice` fails for this reason. Do not weaken or remove that test. This needs a separate application change to secret-ballot tables before a public election.
- **Receipts and Merkle verification are not implemented.** Three Playwright tests are skipped.
- **System admin role and panel do not exist.** The only admin role is group admin (`role = 2`). The system-admin test is skipped.
- The PHP and Playwright suites pass for the implemented features except the ballot-secrecy failure above.

## Files in this folder

| File | Purpose |
| --- | --- |
| `nginx-evoting.conf` | HTTPS site with private-path blocking and upload script blocking |
| `nginx-evoting-log.conf` | Access log format without query strings |
| `php-fpm-evoting.conf` | Separate PHP-FPM pool for the app |
| `verify.sh` | Checks HTTPS, headers, and blocked private paths |
| `evoting-backup.sh` | Daily encrypted restic backup to Backblaze B2 |
| `evoting-restore.sh` | Restore into an empty database, or verify a local dump |
| `evoting-restore-verify.sh` | Weekly restore test into a throwaway database |
| `evoting-error-alert.sh` | Sends recent error logs to a private webhook |
| `*.service`, `*.timer` | systemd units for backup, restore test, and error alerts |
| `backup.env.example`, `alert.env.example` | Environment templates (no real secrets) |

Replace all `vote.example.com` values with the real domain.

## 1. Server preparation

Use an SSH key, disable password SSH login, and keep the host firewall closed except for SSH, HTTP, and HTTPS.

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mariadb-server certbot restic curl gpg ca-certificates software-properties-common

# PHP 8.4.1 or newer (Ubuntu 24.04 default is older, so use the PHP repository)
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.4-fpm php8.4-cli php8.4-mysql php8.4-curl php8.4-mbstring php8.4-xml php8.4-intl composer

# Firewall: allow SSH, HTTP, and HTTPS only
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable
sudo ufw status verbose
```

Make MariaDB listen on loopback only. Create `/etc/mysql/mariadb.conf.d/60-evoting.cnf`:

```ini
[mysqld]
bind-address = 127.0.0.1
skip-name-resolve
```

Then restart and secure it:

```bash
sudo systemctl restart mariadb
sudo mariadb-secure-installation
```

Do not open port 3306 in the firewall.

DNS: point `vote.example.com` (A and/or AAAA) to the VM address. Change DNS only after approval; wait for propagation before requesting a certificate.

## 2. Database and least-privilege users

Log in as MariaDB root (`sudo mariadb`) and run the following. Generate two long random passwords on the server, for example with `openssl rand -base64 32`. Do not reuse the root password.

```sql
CREATE DATABASE voting CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Application user: data only, no schema changes.
CREATE USER 'evoting_app'@'localhost' IDENTIFIED BY 'PASTE_APP_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON voting.* TO 'evoting_app'@'localhost';

-- Backup user: read-only dump rights.
CREATE USER 'voting_backup'@'localhost' IDENTIFIED BY 'PASTE_BACKUP_PASSWORD';
GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, EVENT ON voting.* TO 'voting_backup'@'localhost';

FLUSH PRIVILEGES;
```

Use `127.0.0.1` and a TCP port in the app, or use `localhost` with a socket. The app user must not have `GRANT`, `CREATE`, `DROP`, or `FILE`.

## 3. Deploy the application

Clone the repository on the server outside the web root (for example `/opt/evoting`), then copy only the application folder to `/var/www/evoting`.

```bash
sudo mkdir -p /opt /var/www/evoting /var/log/evoting /etc/evoting
sudo chown "$USER":"$USER" /opt

git clone --branch deploy <REPOSITORY_URL> /opt/evoting
cd /opt/evoting

sudo rsync -a --delete \
  --exclude '.env' --exclude 'uploads/*' \
  /opt/evoting/evoting/ /var/www/evoting/
# Keep the uploads folder writable and do not delete operator uploads.
sudo mkdir -p /var/www/evoting/uploads /var/www/evoting/storage/logs /var/www/evoting/storage/mail
sudo chown -R www-data:www-data /var/www/evoting
sudo find /var/www/evoting -type d -exec chmod 750 {} \;
sudo find /var/www/evoting -type f -exec chmod 640 {} \;

cd /var/www/evoting
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction --no-progress
```

Import the schema as root. For an existing database, apply `database/migrations/2026_phase_deploy.sql` instead and do not drop data.

```bash
sudo mariadb voting < /var/www/evoting/database.sql
# For an existing installation missing the new tables only:
# sudo mariadb voting < /var/www/evoting/database/migrations/2026_phase_deploy.sql
```

Create `/var/www/evoting/.env` with mode `640`, owner `root:www-data` (PHP-FPM runs as `www-data`). Start from `evoting/.env.example` and set:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://vote.example.com
WEBAUTHN_RP_ID=vote.example.com
WEBAUTHN_ORIGIN=https://vote.example.com
APP_KEY=PASTE_OUTPUT_OF_PHP_COMMAND
DB_HOST=127.0.0.1
DB_PORT=3306
DB_USER=evoting_app
DB_PASS=PASTE_APP_PASSWORD
DB_NAME=voting
MAIL_DRIVER=mail
MAIL_FROM=no-reply@vote.example.com
```

Generate `APP_KEY` on the server with `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`. Keep this key secret and back it up; encrypted admin TOTP secrets cannot be read without it. In production, `APP_DEBUG` is forced off even if it is set to `true`.

```bash
sudo chown root:www-data /var/www/evoting/.env
sudo chmod 640 /var/www/evoting/.env
sudo chmod 750 /var/log/evoting
sudo chmod 640 /var/www/evoting/uploads/.htaccess /var/www/evoting/.htaccess
```

Apache users: the hardened `.htaccess` blocks hidden files, private folders, SQL/log/config files, and PHP in `uploads/`. For Nginx, the equivalent rules are in `nginx-evoting.conf`; `.htaccess` is not read by Nginx.

## 4. Nginx, PHP-FPM, and HTTPS

Install the PHP pool and log format:

```bash
sudo cp /opt/evoting/deploy/php-fpm-evoting.conf /etc/php/8.4/fpm/pool.d/evoting.conf
sudo mkdir -p /var/lib/php/sessions/evoting
sudo chown www-data:www-data /var/lib/php/sessions/evoting
sudo chmod 700 /var/lib/php/sessions/evoting
sudo cp /opt/evoting/deploy/nginx-evoting-log.conf /etc/nginx/conf.d/evoting-log-format.conf
sudo nginx -t
sudo systemctl restart php8.4-fpm
```

Logs must stay private: `nginx-evoting-log.conf` removes query strings from access logs; `/var/log/evoting` is owned by root and readable only by the admin group. App logs use the sanitizer in `src/bootstrap.php` and must not contain ballots, passwords, or voter-to-choice links.

### Get the certificate first

The full HTTPS config needs certificate files. Create `/var/www/certbot`, then temporarily enable an HTTP-only site for the ACME challenge:

```nginx
# /etc/nginx/sites-available/evoting-http
server {
    listen 80;
    listen [::]:80;
    server_name vote.example.com;
    location /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }
    location / {
        return 404;
    }
}
```

```bash
sudo ln -sf /etc/nginx/sites-available/evoting-http /etc/nginx/sites-enabled/evoting-http
sudo nginx -t && sudo systemctl reload nginx
sudo certbot certonly --webroot -w /var/www/certbot -d vote.example.com --agree-tos -m admin@example.com --no-eff-email
```

Now replace the temporary site with the full HTTPS config:

```bash
sudo rm -f /etc/nginx/sites-enabled/evoting-http /etc/nginx/sites-enabled/default
sudo cp /opt/evoting/deploy/nginx-evoting.conf /etc/nginx/sites-available/evoting
sudo sed -i 's/vote\.example\.com/YOUR_REAL_DOMAIN/g' /etc/nginx/sites-available/evoting
sudo ln -sf /etc/nginx/sites-available/evoting /etc/nginx/sites-enabled/evoting
sudo nginx -t
sudo systemctl reload nginx
```

Check automatic renewal:

```bash
systemctl list-timers | grep -i certbot
sudo certbot renew --dry-run
```

The Nginx config blocks direct access to `.env`, `.htaccess`, `config/`, `src/`, `storage/`, `vendor/`, `database/`, `bin/`, `tests/`, `.git/`, SQL/log/config files, and `.php` files under `uploads/`. It runs PHP only for existing `.php` files through the dedicated FPM pool.

## 5. Admin second factor (TOTP + recovery codes)

Admin roles (`role >= 2`, currently group admins) cannot sign in with a password alone. Enroll each admin from the server CLI after the account exists and is approved. The command prints the TOTP secret and one-time recovery codes once. Do not run it in logged CI jobs or paste the output into chat.

```bash
cd /var/www/evoting
sudo -u www-data php bin/admin_mfa.php init <admin-mobile>
# Check or replace enrollment:
sudo -u www-data php bin/admin_mfa.php status <admin-mobile>
sudo -u www-data php bin/admin_mfa.php reset <admin-mobile>
```

The TOTP secret is encrypted at rest with `APP_KEY` (AES-256-GCM). Recovery codes are stored as password hashes and each works once. Tell admins to store recovery codes offline.

## 6. Deployment checks

```bash
BASE_URL=https://vote.example.com bash /opt/evoting/deploy/verify.sh
```

This checks `/health.php` returns `ok` over HTTPS, HTTP redirects to HTTPS, security headers are present, and private paths and upload scripts are blocked. Run it after every deployment and after Nginx changes. A local PHP server cannot prove Nginx blocking; run this on the real VM.

Use UptimeRobot (or a similar external monitor) for HTTPS uptime:

- Monitor `https://vote.example.com/health.php`, keyword `ok`, 5-minute interval, email/on-call alert.
- Add a second monitor for the public home page.
- Do not use a monitor path that triggers login or voting.

## 7. Encrypted daily backup and tested restore

Use restic with a **private** Backblaze B2 bucket and an application key limited to that bucket. Create the bucket and key manually, then run on the server:

```bash
sudo cp /opt/evoting/deploy/backup.env.example /etc/evoting/backup.env
sudo nano /etc/evoting/backup.env     # fill DB backup password, APP_DIR, B2 values, healthchecks URLs
sudo chown root:root /etc/evoting/backup.env
sudo chmod 600 /etc/evoting/backup.env

# Initialize the encrypted repository once.
sudo bash -c 'set -a; . /etc/evoting/backup.env; set +a; restic init'
```

The daily script dumps the `voting` database without `CREATE DATABASE`/`USE` statements, gzips it, backs up the dump, the app `.env`, and `uploads/` with restic, prunes old snapshots (7 daily, 4 weekly, 6 monthly), and checks 5% of repository data.

Install and enable the timers:

```bash
sudo install -m 700 /opt/evoting/deploy/evoting-backup.sh /usr/local/sbin/evoting-backup.sh
sudo install -m 700 /opt/evoting/deploy/evoting-restore.sh /usr/local/sbin/evoting-restore.sh
sudo install -m 700 /opt/evoting/deploy/evoting-restore-verify.sh /usr/local/sbin/evoting-restore-verify.sh
sudo install -m 700 /opt/evoting/deploy/evoting-error-alert.sh /usr/local/sbin/evoting-error-alert.sh
sudo cp /opt/evoting/deploy/evoting-*.service /opt/evoting/deploy/evoting-*.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now evoting-backup.timer evoting-restore-verify.timer evoting-error-alert.timer
sudo systemctl start evoting-backup.service
sudo journalctl -u evoting-backup.service -n 50 --no-pager
```

Restore test (weekly timer does this automatically into `voting_restore`, then drops it):

```bash
sudo systemctl start evoting-restore-verify.service
sudo journalctl -u evoting-restore-verify.service -n 80 --no-pager
```

Manual production recovery: create a new **empty** database, then run the restore script. `evoting-restore.sh` refuses a non-empty target and refuses the production name `voting` unless `ALLOW_PRODUCTION_RESTORE=yes` is set. It checks required tables and prints row counts.

```bash
# Example: restore latest snapshot into a new empty database first.
sudo -E RESTORE_DB_NAME=voting_recovery ALLOW_PRODUCTION_RESTORE= bash /usr/local/sbin/evoting-restore.sh
```

For an actual production restore, schedule downtime, keep the old database under a different name, create an empty `voting` database, and run with `ALLOW_PRODUCTION_RESTORE=yes RESTORE_DB_NAME=voting`. Never restore over a non-empty database blindly.

Local restore test without restic or a VM: start the local test MariaDB on port 3307, dump `voting_test`, and run `evoting-restore.sh` with `BACKUP_DUMP_FILE` and `RESTORE_DB_NAME=voting_restore`. This verifies dump creation, import into an empty database, table checks, and row counts. It does not prove B2 connectivity or that the real VM's timer works.

Local result on 2026-12-28: `Restored voting_restore: tables=11 users=9 elections=5 candidates=5`; a second run against the same non-empty database was refused with exit code 2.

## 8. Monitoring, health, and error alerts

Backup heartbeat with Healthchecks.io (or equivalent):

- Create a daily check for backup and a weekly check for restore verification.
- Put both ping URLs in `/etc/evoting/backup.env`.
- The backup and restore scripts ping on success and ping `/fail` on failure.

Error alerts:

```bash
sudo cp /opt/evoting/deploy/alert.env.example /etc/evoting/alert.env
sudo nano /etc/evoting/alert.env      # set a private webhook URL
sudo chown root:root /etc/evoting/alert.env
sudo chmod 600 /etc/evoting/alert.env
sudo ALERT_DRY_RUN=1 /usr/local/sbin/evoting-error-alert.sh
```

The alert timer runs every 5 minutes and sends recent `err` and higher messages from Nginx, PHP-FPM, and the backup unit to the webhook. Add a private on-call channel; do not send logs to a public chat or paste secrets. The webhook payload is capped at 3500 characters and comes from sanitized logs.

Also check that the log directory is private:

```bash
sudo chown -R root:adm /var/log/evoting
sudo chmod 750 /var/log/evoting
sudo find /var/log/evoting -type f -exec chmod 640 {} \;
```

## 9. Final checklist

- [ ] Firewall allows only SSH, HTTP, HTTPS; MariaDB is loopback-only.
- [ ] `https://vote.example.com` serves the app; HTTP redirects to HTTPS.
- [ ] Certbot renewal timer is active and `certbot renew --dry-run` passes.
- [ ] `verify.sh` passes on the real VM, including private paths and upload scripts.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `WEBAUTHN_RP_ID`/`WEBAUTHN_ORIGIN` use the real domain, and `APP_KEY` is set and backed up.
- [ ] Admin MFA is enrolled for every admin; recovery codes are stored offline.
- [ ] `evoting-backup.service` succeeds and a restore into an empty database passes.
- [ ] UptimeRobot, Healthchecks.io, and the error-alert webhook are configured and tested.
- [ ] Ballot-secrecy, receipt/Merkle, and system-admin gaps are resolved before a binding public election.

## What cannot be verified from the development workstation

This guide and its scripts were checked locally for syntax and local restore behavior only. Live HTTPS, DNS, Certbot, Nginx private-path blocking, firewall rules, Backblaze B2/restic, and systemd timers must be run and observed on the real Linux VM.
