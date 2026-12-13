# Features

Legend: ✅ implemented and tested · 🟡 foundation in place (service/data, UI pending) · ⬜ planned (phase)

## Platform and tenancy
| Feature | Status |
|---|---|
| Multi-tenant isolation (fail-closed scope, write guards) | ✅ |
| Path-based workspaces `/t/{slug}` | ✅ |
| Custom domain / subdomain management with DNS TXT verification | ✅ (DNS/SSL configured by the operator in the host panel) |
| Workspace lifecycle: suspend, reactivate, archive, restore, permanent deletion after retention | ✅ |
| 10-step client onboarding wizard | ✅ |
| Workspace data export (JSON) | ✅ |
| Ownership transfer, resend owner invitation | ✅ |
| Industry templates (38) with editor: create, duplicate, deactivate, delete unused | ✅ |
| Module catalogue (40) with dependencies, per-tenant toggles and plan-driven entitlements | ✅ |
| White-label branding editor: colours, text, terminology, module names, logos/favicon/images, delegation to Company Admin | ✅ |
| Audit log (append-only, redacted) with platform and company viewers | ✅ |
| Super Admin dashboard (live operational + commercial metrics) | ✅ |
| Tenant-aware jobs, cache, storage | ✅ |

## Authentication and security
| Feature | Status |
|---|---|
| Tenant sign-in (branded, per workspace, tenant-bound session) | ✅ |
| Platform (Super Admin) sign-in, separate guard | ✅ |
| Invitation acceptance (new and existing accounts) | ✅ |
| Password reset (per area) | ✅ |
| TOTP two-factor authentication with recovery codes | ✅ |
| Mandatory MFA for platform staff; optional company-wide policy | ✅ |
| Rate limiting and account lockout with alerts | ✅ |
| Sign-in history and new-device alerts | ✅ |
| Device / session list and revocation | ✅ |
| Password change (revokes other sessions) | ✅ |
| Security headers and nonce-based CSP | ✅ |
| Email change with re-verification | ⬜ (5/12) |
| Time-boxed, client-approved, read-only support access | ✅ |

## Access control
| Feature | Status |
|---|---|
| Permission catalogue with platform/tenant guards | ✅ |
| 3 platform + 16 tenant default roles | ✅ |
| Custom tenant roles with visual permission matrix and data scopes | ✅ |
| Backend enforcement (`can:`), permission-aware navigation | ✅ |
| Data-scope resolution (own/team/department/branch/all) | ✅ resolution · ⬜ record-level policies as modules ship (5+) |
| Member management (invite, roles, suspend, reactivate, sign out everywhere) | ✅ |
| Platform staff management (add, role, deactivate, resend link) | ✅ · custom platform roles ⬜ |

## Commercial
| Feature | Status |
|---|---|
| Plans: fixed, per-employee, module-based, custom, lifetime; limits, modules, feature flags | ✅ |
| Subscription lifecycle: trial, renewal, grace, expiry, cancel, resume, upgrade (prorated), downgrade (scheduled) | ✅ |
| Plan → module entitlements with manual overrides; shared limit enforcement | ✅ |
| Invoices (numbering, tax, coupons, multi-currency, PDF), manual payments, receipts | ✅ |
| Razorpay / Stripe / PayPal checkout with verified, idempotent webhooks | ✅ (needs live credentials) |
| Renewal / trial reminders, past-due and expiry notices | ✅ |
| Expired-workspace restrictions (read-only or billing-only), no data deletion | ✅ |
| Commercial KPIs (MRR, ARR, outstanding, renewals, collected) | ✅ (per currency) |

## HR modules (✅ built and tested · ⚠️ built with stated limits · ⬜ not built)

| Area | Status | Notes |
|---|---|---|
| Organisation (branches, departments, designations, grades, cost centres, legal entities, business units), org chart | ✅ | |
| Employee records, encrypted identity/bank fields, history, education & experience, CSV/XLSX import/export, portal invitation | ✅ | |
| Record-level data scopes (own/team/department/branch/all) | ✅ | Applied across modules, API and reports |
| Attendance (web punch, regularisation, night shifts, day close), shifts & rosters, holidays | ✅ | Punch policy: open / site (IP ranges or GPS geofence) / rotating QR kiosk; biometric CSV/XLSX import; overtime minimum + rounding |
| Leave types, accrual, carry-forward, half days, approvals, balances | ✅ | |
| Payroll runs, proration, LOP, payslips PDF, bank file, salary revisions, GL journal export | ⚠️ | Configurable statutory rule packs (contributions, professional tax, simplified progressive income tax). Templates are examples — the company verifies every value; no country is claimed compliant |
| Expenses, reimbursements, loans/advances, benefits | ✅ | |
| Recruitment ATS, public career page, interviews, offers, hire → employee | ✅ | Pre-joining portal (private link: details + documents copied on hire); candidate erasure and retention purge |
| Onboarding/offboarding checklists, resignations, exit interview, F&F settlement | ⚠️ | Settlement pre-fill is not a statutory calculation |
| Performance review cycles (self + manager), goals/OKRs with check-ins | ✅ | 360° feedback (optionally anonymous), improvement plans (objectives, check-ins, acknowledgement), custom rating scales (2–10 levels) |
| Tasks, projects (Kanban), weekly timesheets with approval, time report | ✅ | |
| Learning (courses, assignments, certification expiry), training sessions | ✅ | |
| Assets, documents (versions, acknowledgements), helpdesk (SLA), announcements | ✅ | |
| Recognition, celebrations, suggestions, anonymous surveys (eNPS) | ✅ | |
| Confidential grievances (audited), disciplinary records | ✅ | Not legal advice (stated in UI) |
| Travel (advance, settlement), visitors, compliance calendar | ⚠️ | Compliance tracks company-entered items only; no legal claims |
| Succession planning, workforce (headcount) planning | ✅ | |
| Custom fields (employee) | ✅ | |
| Form builder, approval workflows (manager / dept head / role / user) | ✅ | Parallel groups, conditional steps, escalation timers, delegation; can drive leave and expense approvals |
| HR letters (templates, requests, numbered PDF) | ✅ | |
| Standard reports, employee report builder (saved, CSV), HR analytics | ✅ | Dashboard builder: drag-and-drop order, card widths, workspace default layout |
| ESS / MSS portals | ✅ | |
| Notification centre (in-app + email, per-category preferences) | ✅ | Optional SMS (Twilio / MSG91 / own gateway), WhatsApp (Twilio / Meta Cloud API template), push (FCM); per-member opt-in, daily cap, delivery log |
| REST API v1 (Sanctum, workspace-bound tokens), OpenAPI | ✅ | Token sign-in for apps (MFA-aware), push devices, writes for leave, punch, approvals, expenses, timesheets, tickets, documents; signed outbound webhooks |
| PWA (manifest, service worker, offline page) | ✅ | No offline data by design |
| Translations | ✅ | English and Hindi for every screen (key/placeholder parity checked by `.tools/lang-parity.php`) |
| Backups (pure PHP), restore (CLI), health checks, web installer, release package | ✅ | Optional encryption at rest (XChaCha20-Poly1305, separate key) |
