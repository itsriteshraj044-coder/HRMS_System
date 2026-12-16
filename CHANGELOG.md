# Changelog

## [0.15.0] — 2026-12-16 — Email, MFA and verification removed

### Removed
- All outgoing email and SMTP configuration (`config/mail.php`, `MAIL_*`, installer sender address). Notifications
  are in-app only (plus the optional SMS / WhatsApp / push mirrors); billing notices go to the owner's notification centre.
- Email invitations and "forgot password" reset links, with their tables (`tenant_invitations`, `password_reset_tokens`,
  `platform_password_reset_tokens`).
- Two-factor authentication (TOTP, recovery codes, mandatory MFA for staff, company MFA policy) and `email_verified_at`.
- DNS TXT verification of custom domains: domains are ready on add and routed after activation.
- New-device and account-locked alert emails (both are still recorded in the sign-in history).

### Changed
- Administrators set a temporary password when adding members, employees (sign-in access), workspace owners
  (onboarding wizard) and platform staff, and can reset it later. A temporary password must be changed before anything
  else; API tokens are refused until then.
- Offer and pre-joining links are shown once to HR to share with the candidate; accepting an offer opens the
  pre-joining portal directly.
- Migration `2026_12_24_000100_remove_mail_mfa_and_verification` drops the removed columns and tables.

## [0.14.0] — 2026-12-12 — Phase 14: completion of the deferred scope

### Added
- Attendance punch policy (IP / geofence sites, rotating QR kiosk), biometric import, overtime rounding.
- XLSX employee import/export, legal entities, business units, education and experience history.
- Configurable payroll rule packs (contributions, professional tax, simplified income tax) and GL journal export.
- Candidate pre-joining portal, candidate erasure and retention purge.
- 360° feedback, performance improvement plans, custom rating scales.
- Workflow parallel groups, conditional steps, escalation timers, delegation; leave and expense workflow bindings.
- Dashboard builder (drag and drop, widths, workspace default).
- SMS, WhatsApp and push notification channels with opt-in, daily cap and delivery log.
- API token sign-in, push devices, expense/timesheet/ticket/document endpoints; signed outbound webhooks.
- Backup encryption, authorisation matrix test, dependency audit script, CSP violation reporting.
- Complete Hindi translation with a key/placeholder parity checker. 28 new tests (403 total).

### Fixed
- Report builder "share with everyone" label was overridden by a duplicate translation key.
- Auto-renew toggle passed untranslated on/off words.

## [0.13.0] — 2026-12-23 — Phase 13: Backups, installer, deployment package

### Added
- Pure-PHP database backups and private-file archives with daily schedule, retention, Super Admin download/delete,
  and a CLI-only restore command.
- System health checks (`hrms:doctor` and Super Admin → System & backups) including a cron heartbeat.
- Self-locking web installer (requirements, database, settings, first Super Admin).
- `hrms:package` release builder; full Hostinger/cPanel deployment guide. 7 new tests (375 total).

### Fixed
- Backup downloads are sent as private, non-cacheable responses.

## [0.12.0] — 2026-12-22 — Phase 12: ESS, MSS, PWA, REST API, notifications, translations

### Added
- REST API v1 with workspace-bound Sanctum tokens, token management UI, OpenAPI description.
- Employee and manager self-service portals; self-service contact updates.
- Notification centre with unread badge and per-category email preferences.
- Installable PWA (manifest, service worker, offline page).
- Per-member interface language; Hindi translation of the shared interface. 6 new tests (368 total).

## [0.11.0] — 2026-12-21 — Phase 11: Custom fields, forms, workflows, dashboards, reports, HR letters

### Added
- Custom fields on employee records; multi-step approval workflow engine with inbox; form builder with approvals.
- HR letter templates, requests, issuing and PDF letters.
- Standard reports, employee report builder with saved reports and CSV, HR analytics dashboard.
- Per-user dashboard layout. 7 new tests (362 total).

### Changed
- Reporting managers get `reports.view` for their team.

## [0.10.0] — 2026-12-20 — Phase 10: Operations, engagement, employee relations, planning

### Added
- Asset register and assignments; documents with versions and acknowledgements; helpdesk with SLA;
  targeted announcements.
- Recognition wall, celebrations, suggestion box; anonymous surveys with eNPS and protected results.
- Confidential grievances (audited access); disciplinary records with employee acknowledgement.
- Travel requests with advances and settlement; visitor log; compliance calendar with reminders and evidence;
  succession planning; workforce (headcount) planning.
- Shared secure file storage helper and hourly operations tick. 14 new tests (355 total).

## [0.9.0] — 2026-12-19 — Phase 9: Performance, goals, tasks, projects, timesheets, learning, training

### Added
- Review cycles with self-review, manager review, acknowledgement and rating distribution.
- Goals/OKRs with weights, alignment, check-ins and weighted progress.
- Tasks (subtasks, comments, priorities) and projects (members, Kanban board, hour budget).
- Weekly timesheets with approval and a time report with CSV export.
- Courses with assignments, progress, certification expiry; training sessions with capacity,
  registration, attendance and feedback. 13 new tests (341 total).

### Fixed
- Timesheet lookup by week uses a date comparison (SQLite stored a time part).

## [0.8.0] — 2026-12-18 — Phase 8: Recruitment, onboarding, offboarding

### Added
- Hiring requisitions with approval; job openings; public branded career page with résumé upload and consent.
- Candidate pipeline board, notes, ratings, interviews with panel notifications and feedback.
- Offer letters with secure single-use candidate response links; convert hired candidate to employee.
- Onboarding/offboarding checklist templates and per-employee checklists with role-based task completion.
- Resignations with approval (notice period + offboarding checklist), exit interviews,
  full & final settlement (pre-filled, editable, approve → pay). 12 new tests (328 total).

## [0.7.0] — 2026-12-17 — Phase 7: Payroll, expenses, reimbursements, loans, benefits

### Added
- Salary components and effective-dated salary revisions; payroll runs with proration, loss of pay,
  adjustments, approval lock, release, bank file and payslip PDFs.
- Expense claims with receipts and limits, manager approval, reimbursements (direct or via payroll).
- Loans and salary advances with EMI recovery through payroll.
- Benefit plans with contributions and enrolment. 7 new tests (316 total).

## [0.6.0] — 2026-12-16 — Phase 6: Attendance, shifts, holidays, leave

### Added
- Web attendance (punch in/out, night shifts, late/early/overtime), regularisation with approval,
  HR corrections, nightly day close, monthly CSV.
- Shifts with breaks, grace, flexible/core hours, weekly offs; effective-dated roster assignment.
- Holiday calendars per company or branch, optional holidays.
- Leave types, balances (proration, monthly accrual, carry-forward), requests with half days,
  approvals, cancellations, adjustments; HR policy templates create leave types and shifts.
- In-app notifications table (tenant-stamped) and approval/decision notifications.
- Dashboard widgets: My day, Waiting for you. 15 new tests (309 total).

## [0.5.0] — 2026-12-15 — Phase 5: Organisation and employees

### Added
- Branches, departments (hierarchy), designations, grades (salary bands), cost centres.
- Employee records with encrypted identity/bank fields, photo, emergency contacts, lifecycle
  history, probation/notice/exit/rehire, portal invitation, CSV import/export, org chart, My profile.
- Record-level data scopes (own/team/department/branch/all) enforced on employee data.
- HR policy template applied at provisioning (departments, designations, categories).
- Dashboard widget registry and People widget. 15 new tests (294 total).

### Changed
- Employees and Organisation modules are now available (navigation "People").

## [0.4.0] — 2026-12-14 — Phase 4: Subscriptions, licensing, billing

### Added
- Subscription plans (fixed, per-employee, module-based, custom, lifetime; monthly/quarterly/yearly/lifetime)
  with limits, included modules, module prices, feature flags, setup fees, trial and grace days.
- Subscription lifecycle: trial → active → renewal; past due → grace → expired; cancel now / at
  period end; resume; trial extension; auto-renew toggle; upgrades with prorated invoices; downgrades
  scheduled for period end. Daily `hrms:billing-run` (scheduler) is idempotent.
- Plan → module entitlement sync (manual overrides preserved), shared limit enforcement
  (`Entitlements`: employees, administrators, branches, storage) and feature flags (custom domain,
  white-label, API, exports).
- Invoices: gap-free numbering, line items, coupons (percent/fixed, validity, redemption caps, plan
  restriction), tax rates (exclusive/inclusive, per country, snapshotted), multi-currency integer
  money with bcmath, PDF (DomPDF), void, partial and full manual payments with receipts.
- Optional gateways: Razorpay Payment Links, Stripe Checkout, PayPal Orders — signature-verified,
  idempotent webhooks with an event log; amount/currency must match the checkout.
- Expired workspaces: configurable read-only or billing-only access; data never deleted; banner.
- Renewal/trial reminders (7/3/1 days), past-due and expiry emails, invoice and receipt emails.
- Platform: plans, billing settings (coupons, tax rates, gateway status), invoices, webhook log,
  workspace subscription tab, commercial KPIs (MRR, ARR, outstanding, overdue, renewals, collected).
- Company: Billing page (plan, usage vs limits, invoices, PDF, pay online).
- Onboarding step 6 can attach a plan. 45 new tests (279 total).

## [0.3.0] — 2026-12-13 — Phase 3: Super Admin panel, onboarding, branding, industries

### Added
- Super Admin dashboard with live operational metrics and system health.
- Workspace list/detail/edit; suspend, reactivate, archive, restore, permanent deletion after a
  retention period (slug + password re-auth); streaming JSON data export; ownership transfer;
  resend owner invitation.
- 10-step client onboarding wizard (server-validated per step, re-validated at launch, atomic
  provisioning, owner invitation email); HR policy template snapshot.
- Domain management with DNS TXT verification, activation, primary, disable, remove.
- White-label branding editor with secure image uploads (private storage, public asset endpoint)
  and per-field delegation to Company Admins; tenant-side branding page.
- Per-tenant module toggles; industry template editor (create, duplicate, deactivate, delete).
- Platform staff management (set-password onboarding, roles, deactivate, last-super-admin guard).
- Platform and company audit log viewers.
- Time-boxed, client-approved, read-only support access (replaces impersonation).
- Tenant ownership transfer page; logos and favicons in all layouts.
- 86 new tests (234 total).

### Fixed
- Owner-role lookup in `MembershipService::assignRoles` now filters by tenant explicitly.
- `RoleManager` audit entries carry the tenant explicitly.
- Portable SQL for industry distribution (no `HAVING` without `GROUP BY`).

### Changed
- `/platform` is now the dashboard (account security moved to `/platform/account/security`).
- Platform password-reset/set-password links valid for 60 minutes (was 30).

## [0.2.0] — 2026-12-12 — Phase 2: Authentication, RBAC enforcement, security

### Added
- Tenant sign-in per workspace (branded, tenant-bound sessions) and a separate platform sign-in.
- Invitation acceptance for new and existing accounts; password reset per area (separate brokers).
- TOTP MFA (RFC 6238, replay-protected) with QR enrolment and hashed single-use recovery codes;
  mandatory for platform staff, optional company-wide policy for members.
- Rate limiting, account lockout (5 failures → 15 min, configurable) with alert emails, new-device sign-in alerts, sign-in history.
- Device/session list and revocation; password change; custom DB session handler (`platform_admin_id`).
- `Gate::before` permission resolution (`TenantAccess`, data scopes); `tenant.member`, `area.guest`,
  `platform.mfa` middleware; security headers with a nonce-based CSP.
- Tenant admin UI: members (invite, roles, suspend, reactivate, sign out everywhere), roles with a
  visual permission matrix, security policy, real-data dashboard; account security pages for both areas.
- App shell (responsive sidebar, user menu), auth layouts, form components, translations.
- Queued notifications (encrypted when carrying tokens) and a cron-driven bounded queue worker.
- 86 new tests (148 total).

### Fixed
- `IdentifyTenant` now runs before authentication middleware (suspended/archived tenants rejected first).
- `{tenant}` route parameter no longer shifts into controller model arguments.
- New `User`/`PlatformAdmin` instances carry DB defaults (`is_active`, `failed_login_attempts`).

### Changed
- `sessions.guard` replaced by `sessions.platform_admin_id`.

## [0.1.0] — 2026-12-11 — Phase 1: Foundation

### Added
- Laravel 12 project with Livewire 3, Sanctum 4, Tailwind 4, Lucide icons, self-hosted Inter font.
- Foundation schema: global users, platform admins, tenants, domains, settings, branding,
  memberships, invitations, industries, modules, tenant modules, permissions, roles, role and
  membership pivots, audit logs; `guard` column on sessions.
- Tenancy core: `TenantContext`, fail-closed `TenantScope`, `BelongsToTenant`,
  `MapTenantDomain`, `IdentifyTenant`, `EnsureModuleEnabled`, tenant-aware jobs, cache and storage.
- Services: tenant provisioner, module manager, role template synchronizer, permission matcher,
  catalogue synchronizer, audit logger, branding sanitizer, theme palette, terminology.
- Catalogues: 40 modules, 39 permissions, 19 role templates, 38 industry templates.
- Commands: `hrms:catalogue`, `hrms:platform-admin`. `DemoTenantsSeeder` (non-production).
- Views: platform landing, branded tenant workspace page, workspace-unavailable page.
- 62 automated tests (isolation, provisioning across 3 industries, modules, RBAC templates,
  routing and domains, jobs, branding safety, audit, platform admin creation).
- Documentation set: README, ARCHITECTURE, DATABASE, FEATURES, DEVELOPMENT_PLAN, PROGRESS,
  SECURITY, API, DEPLOYMENT, CHANGELOG.
