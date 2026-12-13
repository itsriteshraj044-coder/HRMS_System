# Automatic deployment (GitHub → Hostinger hPanel Git)

No SSH keys or GitHub secrets are needed.

## How it works

1. **Push to `main`** → GitHub Actions (`.github/workflows/deploy.yml`):
   - **Tests**: migration safety check (migrations that were already pushed may never be edited or deleted), Vite
     build, full PHPUnit suite. If anything fails, nothing is published.
   - **Publish**: production build (`composer install --no-dev`, `npm run build`) and commit of the ready-to-run
     application (including `vendor/` and `public/build/`) to the **`deploy`** branch, with `release.json`
     (the commit id) and a root `.htaccess` that serves only `public/`.
2. **Hostinger hPanel Git** pulls the `deploy` branch into `public_html` (webhook → automatic).
3. **Server cron** (`schedule:run`, every minute) runs `hrms:post-deploy`. When `release.json` changed it takes a
   database backup, enables maintenance mode, runs only **new** migrations, syncs the catalogue, clears caches and
   brings the site back up. Result is stored in `storage/app/deployed-release.json`; a failing release is retried at
   most 3 times (see `storage/logs/laravel.log`), then `php artisan hrms:post-deploy --force` retries it manually.

Never touched by a deploy: `.env`, `storage/` (uploads, backups, logs, `installed.json`) — they are not in git.

## One-time setup

### 1. Hostinger

1. hPanel → Websites → add the domain/subdomain for the HRMS and enable SSL.
2. hPanel → Databases → create a MySQL database + user (note the details for the installer).
3. File Manager → **empty** that site's `public_html` (delete `default.php` etc.) — hPanel Git needs an empty folder.
4. hPanel → Advanced → **Git**:
   - Repository: `https://github.com/itsriteshraj044-coder/HRMS_System.git`
   - Branch: **`deploy`** (not `main`)
   - Install path: leave empty (= `public_html`)
   - Create → **Deploy** once.
5. Same page → **Auto Deployment** → copy the webhook URL. Then either
   - GitHub → repo → Settings → Webhooks → Add webhook → paste the URL, content type `application/json`,
     "Just the push event"; **or**
   - GitHub → repo → Settings → Secrets and variables → Actions → new secret `HOSTINGER_WEBHOOK_URL` with that URL
     (the workflow calls it right after publishing).
6. hPanel → Advanced → **Cron Jobs**, every minute (use the PHP path shown by hPanel if `php` is not 8.2+):
   `cd /home/<user>/domains/<domain>/public_html && php artisan schedule:run >> /dev/null 2>&1`

### 2. First install

Open `https://<domain>/install` and complete the web installer (creates `.env`, tables and the first Super Admin).
From then on every push to `main` is live within a few minutes.

## Re-deploy / check

- GitHub → Actions → "Test & publish deploy branch" → Run workflow.
- hPanel → Git → Deploy (pulls the `deploy` branch again).
- Super Admin → System & backups, or `php artisan hrms:doctor`.

Note: the repository uses SHA-256 git objects. If hPanel Git cannot clone it, publish the `deploy` branch to a
separate (SHA-1) repository instead — only the "Commit to the deploy branch" step needs a different URL.
