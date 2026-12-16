# Deployment (Hostinger hPanel / cPanel shared hosting)

No Docker, Redis, Node server or permanent queue worker is needed. You need PHP, MySQL/MariaDB and one cron job.

> Verification status: the application and its installer have been tested on SQLite in the automated test suite.
> They use standard Laravel MySQL drivers, but **no run against a real MySQL server has been done yet** — do a staging
> install first (see PROGRESS.md → Unresolved).

## Requirements

- PHP 8.3+ with: `bcmath ctype curl dom fileinfo intl mbstring openssl pdo pdo_mysql tokenizer xml zip sodium gd`
  (hPanel → Advanced → PHP Configuration → Extensions; cPanel → Select PHP Version → Extensions)
- MySQL 8.0+ or MariaDB 10.6+
- Cron access (hPanel → Advanced → Cron Jobs; cPanel → Cron Jobs)
- SSH is optional (the web installer covers a first install)

## 1. Build the release (on your computer)

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build                  # produces public/build — Node is NOT needed on the server
php artisan hrms:package                 # → build/releases/hrms-<version>-<timestamp>.zip
```

`hrms:package` refuses to run if `public/build` is missing or dev dependencies are installed. The zip excludes `.env`,
tests, `node_modules`, `.git` and storage contents (an empty storage skeleton is included).

## 2. Database

1. hPanel → Databases → MySQL Databases (cPanel: MySQL® Databases).
2. Create a database and a user with a strong password; grant the user ALL privileges on that database.
3. Note host (usually `localhost`), database name, user and password.

## 3. Upload files and set the document root

Upload and extract the zip to e.g. `~/hrms/` (File Manager → Extract).

**Option A (preferred): document root = `public/`.** hPanel → Websites → (domain) → Advanced → change the document root
to `hrms/public` (cPanel: Domains → document root).

**Option B: fixed `public_html`.** Keep the project in `~/hrms/` (outside `public_html`), copy the *contents* of
`hrms/public/` into `public_html/` (including `.htaccess`, `sw.js`, `offline.html`, `icons/`, `build/`), then edit
`public_html/index.php`:

```php
require __DIR__.'/../hrms/vendor/autoload.php';
$app = require_once __DIR__.'/../hrms/bootstrap/app.php';
```

Either way, `.env`, `storage/`, `vendor/` and `database/` are never web-accessible. Make `storage/` and `bootstrap/cache/`
writable (755 directories / 644 files are usually enough on Hostinger).

## 4a. Install with the web installer (no SSH)

Open `https://your-domain/install`:

1. **Server check** — PHP version, extensions, writable folders. Fix anything red in the hosting panel and reload.
2. **Database** — enter the details from step 2. The connection is tested, written to `.env`, tables are created and the
   module/permission catalogue is installed (can take up to a minute).
3. **Settings & first Super Admin** — product name, site URL, main domain, and the Super Admin account
   (strong password required).

The installer then writes `storage/app/installed.json` and every `/install` URL returns 404. It also sets
`APP_ENV=production`, `APP_DEBUG=false` and database-backed sessions/cache/queue in `.env`.

## 4b. Install over SSH (alternative)

```bash
cd ~/hrms
cp .env.example .env            # then edit DB_*, APP_URL, HRMS_CENTRAL_DOMAINS
echo "HRMS_INSTALLED=true" >> .env
php artisan key:generate --force
php artisan migrate --force
php artisan hrms:catalogue      # modules, permissions, industries, system roles (idempotent)
php artisan hrms:platform-admin # interactive; no default passwords exist
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## 5. Environment settings to review (`.env`)

```dotenv
APP_URL=https://hrms.example.com
HRMS_CENTRAL_DOMAINS=hrms.example.com,www.hrms.example.com
# HRMS_SUBDOMAIN_BASE=example.com     # only with wildcard DNS + wildcard SSL
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true

# Backups (defaults shown)
HRMS_BACKUP_RETENTION_DAYS=14
HRMS_BACKUP_FILES=true
HRMS_BACKUP_TIME=01:30
# Encrypt backups at rest: generate with `php artisan hrms:backup-key` and keep a copy OFF the server
HRMS_BACKUP_KEY=

# Phone country code for SMS/WhatsApp when employee numbers have none; optional strict-CSP report-only header
HRMS_DEFAULT_PHONE_CODE=+91
HRMS_CSP_REPORT_STRICT=false

# Optional payment gateways (see .env.example): RAZORPAY_*, STRIPE_*, PAYPAL_*
```

## 6. Cron (required)

```
* * * * * cd /home/<user>/hrms && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler runs everything in bounded jobs: queue draining (`queue:work --stop-when-empty --max-time=50`, so queued notifications
and webhooks are delivered), daily billing lifecycle (02:00), hourly attendance day close, hourly helpdesk SLA / compliance reminders and
approval escalations, webhook retries (every 5 minutes), daily candidate-retention purge (03:10), daily
backups (01:30) and a heartbeat. **Without this cron entry queued notifications are not delivered and no backup is taken.** On some hosts the
PHP binary is e.g. `/usr/bin/php8.3` — use the path shown in the hosting panel.

## 7. First sign-in and checks

1. Sign in at `https://<host>/platform/login`. The application sends no email: new members, owners and staff get a
   temporary password from an administrator and must change it on first sign-in; forgotten passwords are reset by an
   administrator (members → workspace admin, owners → Super Admin → Workspaces, staff → Super Admin → Staff).
2. Super Admin → **System & backups**: every health check should be green once cron has run for a minute. The same checks
   run from SSH with `php artisan hrms:doctor` (exit code 1 when something is wrong).
3. Create a plan (Commercial → Plans) and onboard the first client (Clients → Onboard a client).

## 8. Domains and SSL

- **Path-based (default):** `https://hrms.example.com/t/{company}` — no DNS changes per client.
- **Custom domain** (`hr.client.com`): the client creates a CNAME/A record to your hosting; you add the domain in
  hPanel/cPanel as an addon/parked domain on the same document root and enable SSL (AutoSSL / Let's Encrypt); then in
  Super Admin → Workspaces → (client) → Domains, add the domain and click **Activate** (there is no DNS ownership
  check — only add domains you have confirmed belong to the client). The application does not configure DNS or certificates itself.
- **Subdomains** need wildcard DNS and a wildcard certificate (often unavailable on shared plans).
- The REST API is served at `/api/v1/t/{company}/…` on any of these hosts (see API.md).
- The PWA service worker (`/sw.js`) requires HTTPS.

## 9. Backups and restore

- Automatic: daily database dump (`hrms-db-*.sql.gz`, pure PHP — no `mysqldump` needed) and private files archive
  (`hrms-files-*.zip`) in `storage/app/backups`, pruned after the retention period (the newest of each kind is kept).
- Manual: Super Admin → System & backups → **Back up now**, or `php artisan hrms:backup`.
- **Encryption**: set `HRMS_BACKUP_KEY` (from `php artisan hrms:backup-key`) and archives are written as `*.enc`
  (XChaCha20-Poly1305). Store the key separately — without it encrypted backups cannot be restored.
  `php artisan hrms:backup-decrypt <file>.enc` produces the plain archive.
- **Keep copies off the server**: download them from the System page regularly.
- Restore (destructive, SSH only): take a fresh backup, then
  `php artisan hrms:backup-restore hrms-db-YYYYMMDD-HHMMSS.sql.gz[.enc] --force` (encrypted dumps are decrypted with the key); restore files by extracting the files archive
  into `storage/app/`. Run `php artisan migrate --force` if the backup came from an older version.

## 10. Updating to a new release

```bash
php artisan hrms:backup            # safety copy first
php artisan down
# upload and overwrite the application files (keep .env and storage/)
php artisan migrate --force
php artisan hrms:catalogue
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

Without SSH: put the site in maintenance from the hosting panel, upload the files, and run the commands through the
hosting panel's terminal or a one-off cron entry.

## Troubleshooting

| Symptom | Fix |
|---|---|
| Every page redirects to `/install` | Installation not finished, or `storage/app/installed.json` was deleted. If installed over SSH, set `HRMS_INSTALLED=true` |
| 500 error / blank page | Check `storage/logs/laravel.log`; ensure `storage/` and `bootstrap/cache/` are writable and `APP_KEY` is set |
| Every page 404 on the main domain | Add the host to `HRMS_CENTRAL_DOMAINS` (unknown hosts are rejected by design) |
| CSS/JS missing | `public/build` wasn't uploaded — run `npm run build` locally and upload it |
| `could not find driver` | Enable `pdo_mysql` in the PHP configuration |
| Notifications / webhooks are delayed | Cron missing (System page → "Cron / scheduler" is red); check `failed_jobs` |
| "Recent database backup" warning | Cron not running at 01:30, or `storage/app/backups` not writable |
| Installer database step times out | Raise `max_execution_time` temporarily, or use the SSH install path |
| API returns 401 | Token expired/revoked, used on a different workspace, or the member was suspended |
