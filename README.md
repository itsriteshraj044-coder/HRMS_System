# HRMS Cloud — multi-tenant white-label HRMS

A commercial, multi-tenant HR platform. One installation serves many client organisations,
each with its own isolated workspace, branding, modules, roles and data. Built for standard
PHP/MySQL hosting (Hostinger, cPanel). It doesn't need Docker, Redis or a Node server.

**Status:** all 13 planned phases are built (v0.13.0) and covered by 375 automated tests on SQLite.
Before production: run against MySQL, do browser QA and test payment gateways with sandbox keys —
see [PROGRESS.md](PROGRESS.md) ("Unresolved" and "Not built").

## What's inside
Super Admin panel (clients, onboarding wizard, plans, subscriptions, invoices, gateways, branding, domains,
system health & backups) and per-company workspaces with: employees & organisation, attendance, shifts, holidays,
leave, payroll, expenses, reimbursements, loans, benefits, recruitment & career page, onboarding/offboarding,
performance reviews, goals, tasks & projects, timesheets, learning & training, assets, documents, helpdesk,
announcements, recognition, suggestions, surveys, grievances, disciplinary, travel, visitors, compliance calendar,
succession & workforce planning, custom fields, forms, approval workflows, HR letters, reports & analytics,
ESS/MSS portals, notification centre, REST API, PWA and English/Hindi interface. Details: [FEATURES.md](FEATURES.md).

## Stack
Laravel 12 · PHP 8.3 · MySQL/MariaDB · Blade + Tailwind 4 + Livewire 3 (Alpine) · Sanctum · DomPDF ·
Lucide · database queue/cache/sessions · cron-driven scheduler.

## Local setup

```bash
php .tools/composer.phar install        # or: composer install
cp .env.example .env && php artisan key:generate
echo "HRMS_INSTALLED=true" >> .env      # skip the web installer locally
touch database/database.sqlite          # default local DB is SQLite
php artisan migrate --seed              # schema + catalogues
php artisan db:seed --class=DemoTenantsSeeder   # optional: demo workspaces
php artisan hrms:platform-admin         # create your Super Admin account
npm install && npm run build            # or: npm run dev
php artisan serve
```

Open `http://localhost:8000/t/northwind/login` (demo workspace). The platform panel is at `/platform/login`.
`DemoTenantsSeeder` prints a temporary password for each demo owner; it must be changed on first sign-in.

> The PHP build on the development machine has `pdo_sqlite`, `intl`, `zip` and `sodium` disabled in php.ini.
> Either enable them, or prefix commands with
> `php -d extension=pdo_sqlite -d extension=zip -d extension=intl -d extension=sodium`.

## Production
Use the web installer (`/install`) or the SSH path — see [DEPLOYMENT.md](DEPLOYMENT.md). Useful commands:
`hrms:doctor` (health), `hrms:backup` / `hrms:backup-restore`, `hrms:package` (release zip).

## Tests

```bash
php vendor/bin/phpunit
```

## Documentation
- [ARCHITECTURE.md](ARCHITECTURE.md): system design, tenancy security model, decisions
- [DATABASE.md](DATABASE.md): schema and ER diagrams
- [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md): the 13 phases
- [PROGRESS.md](PROGRESS.md): current status (source of truth), unresolved items, not-built list
- [FEATURES.md](FEATURES.md): feature status matrix
- [SECURITY.md](SECURITY.md) · [API.md](API.md) · [DEPLOYMENT.md](DEPLOYMENT.md) · [CHANGELOG.md](CHANGELOG.md)
