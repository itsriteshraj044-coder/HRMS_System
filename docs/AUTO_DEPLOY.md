# Automatic deployment (GitHub → Hostinger via FTP)

Works on **every** Hostinger plan: it needs no hPanel Git and no SSH. Only FTP and Cron Jobs, which every plan has.

## How it works

1. **Push to `main`** → GitHub Actions (`.github/workflows/deploy.yml`):
   - **Tests**: migration safety check (migrations that were already pushed may never be edited or deleted), Vite
     build, full PHPUnit suite. If anything fails, nothing is uploaded.
   - **Build**: production build (`composer install --no-dev`, `npm run build`) of the ready-to-run application
     (including `vendor/` and `public/build/`), a root `.htaccess` that serves only `public/`, and `release.json`
     (the commit id).
   - **FTP upload**: incremental sync into `public_html`. Only changed files are sent (the first upload is the full
     application and takes longer, roughly 10–20 minutes). The sync state is kept on the server in
     `.ftp-deploy-sync-state.json` (not reachable from the web). `release.json` is uploaded **last**.
2. **Server cron** (`schedule:run`, every minute) runs `hrms:post-deploy`. When `release.json` changed it takes a
   database backup, enables maintenance mode, runs only **new** migrations, syncs the catalogue, clears caches and
   brings the site back up. Result is stored in `storage/app/deployed-release.json`; a failing release is retried at
   most 3 times (see `storage/logs/laravel.log`), then `php artisan hrms:post-deploy --force` retries it manually.

Never touched by a deploy: `.env`, `storage/` uploads/backups/logs/`installed.json`, `bootstrap/cache`.

## One-time setup

### 1. Hostinger

1. hPanel → Websites → add the domain/subdomain for the HRMS and enable SSL.
2. hPanel → Databases → create a MySQL database + user (note the details for the installer).
3. File Manager → that site's `public_html` → delete `default.php` (and anything else Hostinger put there).
4. hPanel → Files → **FTP Accounts** → create an FTP account whose directory is that site's **`public_html`**
   (e.g. username `deploy`, a strong password). Note the **FTP host** shown on that page (an IP or `ftp.<domain>`)
   and the full username (Hostinger shows it like `u123456789.deploy`).
5. hPanel → Advanced → **Cron Jobs**, every minute (use the PHP path shown by hPanel if `php` is not 8.2+):
   `cd /home/<user>/domains/<domain>/public_html && php artisan schedule:run >> /dev/null 2>&1`

### 2. GitHub

Repo → Settings → Secrets and variables → Actions:

| Kind     | Name             | Value                                                         |
|----------|------------------|---------------------------------------------------------------|
| Secret   | `FTP_SERVER`     | FTP host from step 4 (no `ftp://`)                            |
| Secret   | `FTP_USERNAME`   | full FTP username, e.g. `u123456789.deploy`                   |
| Secret   | `FTP_PASSWORD`   | its password                                                  |
| Variable | `FTP_PROTOCOL`   | optional: `ftp` if the upload fails with a TLS error (default `ftps`) |
| Variable | `FTP_SERVER_DIR` | optional: folder inside the FTP login, ending in `/`, e.g. `domains/<domain>/public_html/` — only if your FTP account does **not** open directly in `public_html` (default `./`) |

Then GitHub → Actions → "Test & deploy to Hostinger (FTP)" → **Run workflow** (or just push to `main`).

### 3. First install

When the first upload has finished, open `https://<domain>/install` and complete the web installer (creates `.env`,
tables and the first Super Admin). From then on every push to `main` is live within a few minutes.

## Re-deploy / check

- GitHub → Actions → "Test & deploy to Hostinger (FTP)" → Run workflow.
- Full re-upload (e.g. files were changed by hand on the server): delete `.ftp-deploy-sync-state.json` in
  `public_html` with the File Manager, then run the workflow again.
- Super Admin → System & backups, or `php artisan hrms:doctor`.
