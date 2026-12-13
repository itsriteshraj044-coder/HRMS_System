# Architecture

Global multi-tenant, white-label HRMS SaaS on Laravel 12 / PHP 8.3 / MySQL, deployable on
shared hosting (Hostinger, cPanel). This document covers the ten Phase 1 analysis items and
records every major technical decision.

---

## 1. System architecture

```
                    ┌───────────────────────────── one Laravel application ─────────────────────────────┐
 Browser / PWA ───► │ MapTenantDomain (global) ─► Router ─┬─ routes/web.php     central: landing, /platform │
 Mobile app (API) ─►│                                     ├─ routes/tenant.php  /t/{tenant}/… (+ domains)  │
                    │                                     └─ routes/api.php     /api/v1/… (Sanctum, Phase 12)│
                    │  Services (Tenancy, Access, Modules, Audit, Catalogue, …)  ─►  Eloquent models       │
                    │  Database queue + cache + sessions  ◄── cron: schedule:run (bounded queue:work)      │
                    └──────────────────────────────────────────────┬─────────────────────────────────────────┘
                                                                   ▼
                                       MySQL / MariaDB (host-provided)   storage/app/private (tenant files)
```

| Layer | Choice | Why |
|---|---|---|
| Framework | Laravel 12, PHP ≥ 8.3 | Mandated; LTS-grade ecosystem |
| UI | Blade + Tailwind 4 + Livewire 3 (bundles Alpine) | Server-rendered, no Node server in production |
| Icons | `lucide` (explicit registry in `resources/js/icons.js`) | ISC licence; only used icons are bundled |
| Font | Inter via `@fontsource-variable/inter` (self-hosted) | OFL; no third-party font CDN (privacy) |
| Auth | Session guards `web` (tenant users) and `platform` (Super Admin) | Strict identity separation |
| API | Sanctum tokens, `/api/v1` | Mandated; tenant-aware abilities |
| Queue / cache / sessions | `database` drivers | No Redis on shared hosting |
| Background work | `schedule:run` cron every minute → bounded `queue:work --stop-when-empty --max-time=50` | No permanent worker |

## 2. Multi-tenant security architecture

**Model:** shared application, shared database, `tenant_id` on every tenant-owned row.

**Core components** (`app/Support/Tenancy`, `app/Models/Concerns`):

| Component | Responsibility |
|---|---|
| `TenantContext` (scoped singleton) | Holds the active tenant; `runAs()` and `bypass()` restore state afterwards |
| `BelongsToTenant` trait | Adds `TenantScope`, stamps `tenant_id` on create, rejects mismatched ids, makes `tenant_id` immutable |
| `TenantScope` | Filters by the active tenant. **Fails closed:** with no context and no explicit bypass it throws `TenantContextMissing` instead of returning all tenants' rows |
| `MapTenantDomain` (global middleware) | Rejects unknown hosts (404); maps verified tenant domains onto `/t/{slug}` routes |
| `IdentifyTenant` (route middleware `tenant`) | Resolves slug, enforces host↔slug agreement, applies status rules, activates context. Runs **before** `SubstituteBindings`, so bound models are always tenant-scoped |
| `EnsureModuleEnabled` (`module:key`) | Blocks direct URL/API access to modules a tenant isn't entitled to, or that aren't built yet |
| `TenantAware` job trait + `RestoreTenantContext` | Captures the tenant at dispatch and restores it at run time; refuses tenantless jobs; drops jobs for suspended or archived tenants |
| `TenantCache` | Prefixes cache keys with `tenant:{id}:` |
| `TenantStorage` | Private-disk paths `tenants/{public_id}/…`, with path-traversal checks |
| `AuditLogger` | Append-only log with secrets redacted, attributed to the tenant and actor |

**Rules**
- The tenant is resolved only from a verified domain or the URL slug, then confirmed against
  the authenticated user's membership (Phase 2). The app never trusts a `tenant_id` sent by the browser.
- Platform code reads across tenants only inside an explicit `TenantContext::bypass()` or
  `Model::withoutTenancy()`. Code review should flag both.
- Users are global identities that join tenants through `tenant_memberships`. One person can
  belong to several tenants without a duplicate account.
- **Platform admins live in a separate table and guard** (`platform_admins`, guard `platform`),
  so no tenant-side role edit can ever produce a Super Admin.
- Permissions are split by `guard` (`platform` and `tenant`). Tenant roles can only hold tenant permissions.
- **Future dedicated databases:** every tenant query passes through `TenantContext`. An
  enterprise tenant can later get its own connection by switching the default connection in
  `IdentifyTenant`/`RestoreTenantContext`, without changing models.

## 3. Database ER diagram

See [DATABASE.md](DATABASE.md). It has the implemented Phase 1 schema plus the full planned
schema for all modules, both as Mermaid ER diagrams.

## 4. Module dependency map

Source of truth: `database/data/modules.php`. The checks run in `ModuleManager`, and the
catalogue is tested for unknown and circular dependencies.

```mermaid
graph LR
  employees((employees core)) & organization((organization core))
  organization --> attendance & recruitment & holidays & visitors & mss
  employees --> attendance & payroll & onboarding & offboarding & performance & tasks & expenses & assets & documents & learning & helpdesk & surveys & ess & mss & benefits & disciplinary & grievances
  holidays --> leave
  employees --> leave
  attendance --> shifts
  payroll --> loans
  performance --> goals & succession
  tasks --> projects --> timesheets
  expenses --> reimbursements & travel
  learning --> training
  announcements --> engagement
  documents --> compliance & hr_letters
  recruitment --> workforce_planning
```

Enabling a module enables its dependencies transitively. Disabling a module that others
depend on is refused unless you cascade. Disabling only flips an entitlement flag, so module
data is never deleted. Core modules (`employees`, `organization`) can't be disabled.
`is_available` marks modules actually built in the current release. Navigation and routes
require both an entitlement and `is_available`.

## 5. Application folder structure

```
app/
  Enums/                    TenantStatus, …
  Http/Controllers/
    Platform/               Super Admin panel (Phase 3+)
    Tenant/                 tenant workspace controllers
    Api/V1/                 REST API (Phase 12)
  Http/Middleware/          MapTenantDomain, IdentifyTenant, EnsureModuleEnabled, …
  Jobs/Concerns|Middleware/ TenantAware, RestoreTenantContext
  Livewire/                 interactive screens (per module)
  Models/ + Models/Concerns BelongsToTenant
  Policies/                 per-model authorisation (Phase 2+)
  Services/
    Access/                 PermissionMatcher, RoleTemplateSynchronizer, DataScope
    Audit/                  AuditLogger
    Catalogue/              CatalogueSynchronizer
    Modules/                ModuleManager
    Tenancy/                TenantProvisioner, TenantResolver, SlugValidator, BrandingSanitizer
    <Module>/               one folder per HR module as phases ship
  Support/Tenancy|Theme/    TenantContext, TenantScope, TenantStorage, TenantCache, ThemePalette, Terminology
database/
  data/                     modules.php, permissions.php, roles.php, industries.php  (catalogues as data)
  migrations/ seeders/ factories/
lang/en/                    all user-facing strings (no hardcoded UI text)
resources/views/            components/, platform/, tenant/
routes/                     web.php (central), tenant.php, api.php, console.php
tests/Feature|Unit/
```

## 6. Route and permission architecture

| Area | Prefix | Guard | Middleware |
|---|---|---|---|
| Public landing | `/` | — | `web` (central hosts only) |
| Super Admin panel | `/platform/…` | `platform` | `web, auth:platform, platform.mfa, platform.context, can:<platform permission>` (nested resources `scopeBindings()`) |
| Branding assets (public) | `/branding/{public_id}/{asset}` | — | `throttle:120,1`; serves only recorded paths |
| Tenant workspace | `/t/{tenant}/…` (+ subdomains / custom domains) | `web` | `web, tenant, auth:web, tenant.member, module:<key>, can:<tenant permission>` |
| Auth screens | `/t/{tenant}/login…`, `/platform/login…` | — | `web, [tenant], area.guest, throttle:auth / auth-email` |
| Career page (public) | `/t/{tenant}/careers` | — | `web, tenant, module:recruitment` |
| REST API | `/api/v1/t/{tenant}/…` | Sanctum | `tenant, auth:sanctum, member, module:<key>, abilities` |

**Permissions** are keyed `<module>.<action>` (e.g. `leave.approve`) and seeded from
`database/data/permissions.php`. A grant (role ↔ permission) carries a **data scope**:
`own < team < department < branch < all`. Policies resolve the widest scope a member holds
and constrain queries to it. Role templates (`database/data/roles.php`) use patterns
(`employees.*`, `*.view`, `!company.ownership.transfer`). `hrms:catalogue` syncs them to every
tenant. A resync only *adds* permissions introduced since the last sync, so a tenant's own
revocations are kept.

## 7. Shared hosting compatibility analysis

| Constraint | Approach |
|---|---|
| No root, no Docker, no Redis | `database` queue, cache and session drivers |
| No long-running workers | Cron `* * * * * php artisan schedule:run`; the scheduler runs `queue:work --stop-when-empty --max-time=50` |
| Execution time and memory limits | Chunked processing (`chunkById`), paginated reports, exports via queued jobs in batches, small per-run payroll batches |
| DB connection limits | One connection per request, no persistent connections, indexed tenant-scoped queries |
| No Node on server | Assets compiled locally (`npm run build`); `public/build` is shipped |
| No Composer on server | Release package includes `vendor/` (`composer install --no-dev --optimize-autoloader` locally) |
| Document root fixed to `public_html` | Two supported layouts, see DEPLOYMENT.md (point the domain to `public/`, or the `public_html` bridge `index.php`) |
| Private files | `storage/app/private`, outside the web root, served only via authorised controllers |
| Custom domains and SSL | Domain mapping lives in the DB. DNS, addon domains and AutoSSL are configured in hPanel/cPanel by the operator. The app never claims to automate them |
| Wildcard subdomains | Optional; needs wildcard DNS and wildcard SSL. Path-based tenancy (`/t/{slug}`) is the default |

## 8. Development milestones

See [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md) (13 phases) and [PROGRESS.md](PROGRESS.md) for current status.

## 9. Testing strategy

- **PHPUnit feature tests** on in-memory SQLite for speed. Migrations stay portable across
  MySQL and SQLite (no engine-specific SQL).
- **Isolation tests are mandatory for every tenant-owned model:** another tenant's id under
  `find`, `update` and `delete`, URL manipulation, API manipulation, jobs, exports and file downloads.
- **Fixtures from three industries** (software development, hospitals, retail) via `TestCase::provision()`.
- **Authorisation matrix tests** per phase: each route is checked against roles with and
  without the permission, and in/out of scope.
- **Money, time and payroll** use deterministic unit tests for rounding, midnight-crossing
  shifts, DST and proration.
- **Before release:** run the suite against MySQL 8 / MariaDB 10.6+ too (`DB_CONNECTION=mysql
  php vendor/bin/phpunit`). The current environment has no local MySQL. See PROGRESS.md.

## 10. Production deployment strategy

See [DEPLOYMENT.md](DEPLOYMENT.md). In short: build locally (composer `--no-dev` and `npm run build`), then
upload the release package by FTP, File Manager or SSH. Set `.env`, point the document root at
`public/`, run migrations (`php artisan migrate --force && php artisan hrms:catalogue`) by SSH or
the installer (Phase 13), add the cron entry, and cache config, routes and views.

---

## 11. Subsystems added in Phases 4–13

- **Module services** live in `app/Services/<Area>` (Billing, Hr, Time, Payroll, Talent, Performance, Work, Learning,
  Operations, Customisation, Workflow, Reporting, System). Controllers stay thin; rules (self-approval, scopes,
  state machines) are in services and covered by feature tests.
- **Shared registries:** dashboard widgets (`Support\Dashboard\Widgets`, per-user layout), HR policy appliers
  (`HrPolicyApplier`), workflow completion handlers (`WorkflowService::onComplete`), morph aliases (`MorphMap`).
- **Generic notifications:** `RequestSubmittedNotification`, `RequestDecidedNotification`, `InfoNotification`
  (mail + tenant-stamped database channel); email opt-out per category via a `NotificationSending` listener.
- **Files:** `Support\Files\SecureFiles` (finfo detection, Office ZIP check, quota, safe downloads).
- **API:** `routes/api.php` → `Api\V1\ApiController`; `tenant` → `auth:sanctum` → `api.token` (workspace binding,
  membership, `api.access`, ability) → the same Gate/RecordScope rules as the web app.
- **Operations:** cron-only scheduler — queue draining, billing lifecycle, attendance close, operations tick (SLA,
  compliance reminders), daily backups, heartbeat. `hrms:doctor` reads the heartbeat.
- **Installer:** `RedirectToInstaller` + `InstallController`; file session/cache until installed; lock file.

## Decision log

| # | Decision | Alternatives considered | Reason |
|---|---|---|---|
| D1 | Single DB with `tenant_id` and a fail-closed global scope | DB-per-tenant; `stancl/tenancy` | Shared hosting limits the number of DBs; fail-closed scope gives safety; context abstraction keeps DB-per-tenant possible later |
| D2 | Custom RBAC instead of `spatie/laravel-permission` | spatie with teams | Needs per-grant data scopes, platform/tenant guard separation and template sync semantics |
| D3 | Separate `platform_admins` table and guard | `is_super_admin` flag on users | Prevents privilege escalation by design |
| D4 | Global `users` + `tenant_memberships` | Tenant-scoped users | One person, many tenants (consultants, group companies); clean invitations |
| D5 | Path-based tenancy default; domains rewritten onto the same routes | Separate domain route groups | One route table, works on any host, simpler URL generation |
| D6 | Catalogues as PHP data files synced to DB | Hardcoded enums | No hardcoded industry or module logic; Super Admin can edit DB copies |
| D7 | Industry template snapshot copied into tenant settings at provisioning | Live reference | Template edits never silently change existing clients |
| D8 | Owners onboard via single-use hashed invitation token | Generated password | No passwords in emails or logs; tokens expire after 72 h by default |
| D9 | `is_available` flag on modules | — | Lets modules be sold or entitled before they ship without exposing unfinished UI |
| D10 | `Model::shouldBeStrict()` outside production | — | Catches N+1 queries, silently dropped attributes and lazy loading early |
| D11 | Web logins are bound to one tenant (`hrms.auth_tenant_id`) | Global login across tenants | Being signed in to company A never grants a session in company B, even for the same person |
| D12 | One set of auth controllers for both areas via `AuthArea` (derived from the route-name prefix) | Duplicate controllers | Same tested code paths; guards, brokers and tables never mix |
| D13 | Own RFC 6238 TOTP instead of a 2FA package | `pragmarx/google2fa` | ~100 lines, verified against RFC vectors, no extra dependency; QR via `bacon/bacon-qr-code` (BSD-2) |
| D14 | `IdentifyTenant` runs before authentication and removes `{tenant}` from controller params | — | Status rules apply before auth; positional controller params stay correct |
| D15 | Recovery codes rendered in the POST response, never flashed | Flash + redirect | Secrets never persisted in the session store |
| D16 | Sessions store `user_id` and `platform_admin_id` | Single `user_id` + guard column | Both identities can coexist in one browser and be listed and revoked independently |
| D17 | `platform.context` middleware = explicit tenant-scope bypass for platform routes, plus `scopeBindings()` | Per-query `withoutTenancy()` | One audited place for cross-tenant access; nested resources can't be addressed under the wrong tenant |
| D18 | Support access = client-approved, read-only, time-boxed grant | Impersonation | The prompt forbids unrestricted impersonation; clients keep control and see every view in their audit log |
| D19 | Domain ownership via DNS TXT behind a `DnsResolver` interface | HTTP file challenge | Works before the domain points at the host; testable with a fake; no DNS/SSL automation claimed |
| D20 | Branding images on the private disk + a dedicated public endpoint | `storage:link` public disk | Only recorded paths are served, with strict headers; no directory exposure |
| D21 | Wizard state in the session, validated per step and re-validated at launch | Draft tenant rows | No half-provisioned tenants; provisioning stays one transaction |
| D22 | Permanent deletion only after an archive retention period | Immediate delete | Protects against mistakes and supports contractual retention |
