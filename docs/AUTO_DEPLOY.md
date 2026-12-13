# Automatic deployment (GitHub → Hostinger)

Every push to `main` runs `.github/workflows/deploy.yml`:

1. **Tests** — migration safety check (old migrations may never be edited/deleted), Vite build, full PHPUnit suite.
   If anything fails, nothing is deployed.
2. **Deploy** (only after tests pass):
   - production build (`composer install --no-dev`, `npm run build`) on GitHub — no Node needed on the server;
   - if the site is installed: database backup (`hrms:backup --no-files`) → `artisan down`;
   - rsync of the application to `DEPLOY_PATH` (outside `public_html`) and of `public/` to `PUBLIC_PATH`
     (its `index.php` is rewritten to boot the app from `DEPLOY_PATH`);
   - `migrate --force` (only new migrations), `hrms:catalogue`, config/route/view caches → `artisan up`;
   - smoke test of `APP_URL`.

Never touched on the server: `.env`, `storage/` (uploads, backups, logs, `installed.json`), `public_html/.well-known`,
`.user.ini`, `php.ini`.

## One-time setup

### 1. Hostinger

1. hPanel → Websites → add the domain/subdomain for the HRMS (e.g. `hrms.example.com`) and enable SSL.
2. hPanel → Databases → create a MySQL database + user (note the details for the installer).
3. hPanel → Advanced → SSH Access: enable SSH, note host, port and username; add the deploy **public** key.
4. Pick the folders, e.g. for a domain `hrms.example.com`:
   - `DEPLOY_PATH` = `domains/hrms.example.com/hrms_app` (created automatically, must be outside `public_html`)
   - `PUBLIC_PATH` = `domains/hrms.example.com/public_html`
5. hPanel → Advanced → Cron Jobs (every minute):
   `cd /home/<user>/domains/hrms.example.com/hrms_app && php artisan schedule:run >> /dev/null 2>&1`

### 2. GitHub (repo → Settings → Environments → `production`, or Secrets and variables → Actions)

| Name | Type | Example |
|---|---|---|
| `SSH_PRIVATE_KEY` | secret | private key matching the public key added in hPanel |
| `SSH_HOST` | variable | `82.25.107.148` |
| `SSH_PORT` | variable | `65002` |
| `SSH_USER` | variable | `u123456789` |
| `SSH_KNOWN_HOSTS` | variable | output of `ssh-keyscan -p 65002 82.25.107.148` |
| `DEPLOY_PATH` | variable | `domains/hrms.example.com/hrms_app` |
| `PUBLIC_PATH` | variable | `domains/hrms.example.com/public_html` |
| `APP_URL` | variable | `https://hrms.example.com` |
| `PHP_BIN` | variable (optional) | `php` (default) or e.g. `/opt/alt/php83/usr/bin/php` |

Until these are set, the deploy job is skipped with a warning (tests still run).

### 3. First install

After the first successful deploy open `APP_URL/install` and complete the web installer (it creates `.env`,
tables and the first Super Admin). From then on every push migrates and refreshes caches automatically.

Re-run a deploy manually: GitHub → Actions → "Test & deploy to Hostinger" → Run workflow.
