# Development Plan

> All 13 phases have been built. Some exit criteria below were not implemented; they are listed in PROGRESS.md → "Not built".

Every phase follows the same loop: inspect the code, write a checklist, add migrations, then
services and policies, then UI and validation, then tests. After that, run the full suite,
update the docs and PROGRESS.md, and confirm existing features still work.

| Phase | Scope | Key exit criteria |
|---|---|---|
| **1** | Architecture, schema, project foundation | Tenancy core (fail-closed), identity separation, RBAC data model and templates, module catalogue and dependencies, 38 industry templates, provisioning service, domain resolution, design tokens, docs, isolation tests |
| **2** | Authentication, tenancy enforcement, roles, permissions, security | Tenant login per workspace, invitation acceptance, platform login, password reset (both brokers), email verification, TOTP MFA with recovery codes, rate limiting, lockout, login history, device/session list and revocation, `member` middleware, `Gate`/policy layer with data scopes, custom roles with permission-matrix UI, security headers, audit of auth events |
| **3** | Super Admin panel, onboarding wizard, branding, industries | Platform dashboard from real data, client CRUD, 10-step onboarding wizard on `TenantProvisioner`, suspend/reactivate/archive, domain management with DNS TXT verification, branding editor with logo uploads, Company-Admin-editable branding fields, industry template editor (create/duplicate) |
| **4** | Subscriptions, licensing, billing, module management | Plans (all pricing models), subscriptions and lifecycle (trial, grace, expiry restrictions), limit enforcement, manual payments, invoices and PDF, coupons and taxes, multi-currency, optional Razorpay/Stripe/PayPal with webhook signatures and idempotency, renewal reminders, module toggles UI |
| **5** | Organisation and employee management | Branches, departments, designations, grades, cost centres, legal entities, org chart, employee profile and directory, custom fields hook, import/export (CSV/XLSX), transfers, promotions, timeline, document expiry reminders, encryption of sensitive fields |
| **6** | Attendance, shifts, holidays, leave | Punch (web/mobile/QR/geofence/IP), regularisation, overtime and rounding, midnight and DST-safe shift engine, rosters, holiday calendars, leave policies, accrual engine and ledger, multi-level approvals, team calendar, biometric CSV import |
| **7** | Payroll, expenses, reimbursements, benefits | Configurable payroll engine, versioned rule packs (India pack configurable, others as extension points, not marked compliant until validated), runs, lock and reversal, payslips PDF, bank/journal export, F&F, loans, expenses and reimbursements, benefits |
| **8** | Recruitment, onboarding, offboarding | ATS pipeline, white-label career page, interviews, offers and letters, candidate→employee conversion, retention periods, pre-joining portal, checklists, resignation→clearance→settlement→letters |
| **9** | Performance, tasks, projects, timesheets, training | Review cycles, 360, rating scales, PIPs, goals/OKRs, projects and Kanban, timesheets and approvals, LMS-lite courses and certifications |
| **10** | Assets, documents, helpdesk, engagement | Asset lifecycle, document versioning and acknowledgements, ticketing with SLA, announcements, surveys, recognition, grievances (restricted access), travel, visitors |
| **11** | No-code engine and reporting | Custom field builder, form builder, workflow builder (sequential/parallel/conditional, delegation, escalation, cycle detection), dashboard builder, report builder over whitelisted data sources (no raw SQL), exports |
| **12** | Portals, mobile, API | ESS and MSS portals, responsive polish, PWA (no sensitive caching), `/api/v1` with Sanctum, OpenAPI spec, notification centre (email plus optional SMS/WhatsApp/push) |
| **13** | Hardening and deployment | Security review, full isolation and authorisation matrix, performance pass, backups and restore, web installer (setup token, self-disabling), Hostinger/cPanel guide, FTP release package, user docs |
