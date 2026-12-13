# Progress — persistent source of truth

> Read this first when continuing development in a new session.
> The owner asked (2026-12-11) for ALL remaining phases to be built back-to-back without stopping.

**Last completed phase:** Phase 14, completion of the former "Not built" list (2026-12-12, v0.14.0) — **all 13 phases + Phase 14 built**
**Next:** verification work listed under "Unresolved" (MySQL run, browser QA, sandbox gateways/providers) and the strict-CSP migration.

## Environment notes

- PHP 8.3 (winget build). `pdo_sqlite`, `zip`, `intl` and `sodium` exist but are **not enabled in
  the global php.ini**. Run commands with
  `php -d extension=pdo_sqlite -d extension=zip -d extension=intl -d extension=sodium …`. `gd` and `bcmath` are enabled.
- Composer: `.tools/composer.phar` (git-ignored, SHA-256 verified). `app/helpers.php` is autoloaded (`money()`, `money_input()`).
- Tests: `php -d extension=pdo_sqlite … vendor/bin/phpunit`. Don't use `php artisan test`.
- Frontend: `npm run build` (Tailwind 4 + Vite). Icons must be listed in `resources/js/icons.js`.
- PHP built-in server: start it **from `public/`** with Laravel's `server.php` router.
- Avoid Python/bash heredocs containing `'` inside bash -c (the tool breaks); write scripts to the scratchpad with the Write tool and run them.
- Blade: never put `@endcan`/`@endif` directly after a component closing tag (`</x-slot:actions>@endcan` does not compile); put it on its own line.
- In tests, after a request to a tenant host, later *relative* URLs resolve against that host. Use absolute URLs.
- No local MySQL. Everything has been executed on SQLite only.
- Dev DB: tenants `northwind`, `riverside`, `urban-threads`, `live-demo`.
- The Chrome extension wasn't connected, so UI verification is done via HTTP feature tests.
- Local `.env` has `HRMS_INSTALLED=true` so the web installer stays off for the existing dev database.

## Phase status

| Phase | Status |
|---|---|
| 1 Foundation | ✅ |
| 2 Auth, RBAC enforcement, security | ✅ |
| 3 Super Admin panel, onboarding, branding, industries | ✅ |
| 4 Subscriptions, licensing, billing | ✅ |
| 5 Organisation and employees | ✅ |
| 6 Attendance, shifts, holidays, leave | ✅ |
| 7 Payroll, expenses, reimbursements, benefits, loans | ✅ |
| 8 Recruitment, onboarding, offboarding | ✅ |
| 9 Performance, goals, tasks, projects, timesheets, learning, training | ✅ |
| 10 Assets, documents, helpdesk, announcements, engagement, surveys, grievances, travel, visitors, compliance, disciplinary (+ succession, workforce planning) | ✅ |
| 11 Custom fields, forms, workflows, dashboards, reports, HR letters | ✅ |
| 12 ESS, MSS, PWA, REST API, notifications, translations | ✅ |
| 13 Backups, installer, deployment package | ✅ |
| 14 Former "Not built" scope (attendance policy, XLSX, rule packs, pre-joining, 360°/PIP, advanced workflows, dashboard builder, SMS/WhatsApp/push, API + webhooks, security hardening, full Hindi) | ✅ |

## Conventions for module phases (5+)

- Every tenant-owned model uses `BelongsToTenant`; add its morph alias in `App\Support\MorphMap::modules()`.
- Permissions go in `database/data/permissions.php` under `tenant` with the module key; role
  templates in `roles.php` already reference `employees.*`, `attendance.*` etc. `hrms:catalogue` syncs.
- When a module ships, set its `available` flag (5th element) to `true` in `database/data/modules.php`
  and add navigation in `App\Support\Navigation\Navigation::tenant()` gated by `ModuleManager::isUsable()` + permission.
- Routes: `module:<key>` middleware + `can:<permission>` on every route.
- Record-level visibility uses the data scope from `TenantAccess::scope()` (own/team/department/branch/all).
- Limits: register counters with `Entitlements::registerCounter('max_employees', fn (Tenant) => …)` and
  call `assertCanAdd()` before creating counted records.
- Money: integer minor units + `App\Support\Money` (bcmath). Numbers: `NumberSequence`.
- Generic form components: `x-ui.input`, `x-ui.select`, `x-ui.textarea`; errors for non-field keys
  (`record`, `action`, `workflow`, `limit`, `general` …) are shown by `x-ui.flash`.

## Phase 14 — delivered

- **Attendance:** punch policy (open / site / QR) with sites holding IP ranges, GPS geofence (accuracy ≤ 200 m) and a
  rotating HMAC QR kiosk (`attendance.kiosk`); punch method/location stored; biometric CSV/XLSX import (skips manual /
  regularised days); overtime minimum + rounding. `AttendancePolicy`, `BiometricImporter`, `AttendancePolicyController`.
- **Employees/organisation:** dependency-free `App\Support\Spreadsheet\Xlsx` (read/write); XLSX import/export; legal
  entities and business units; education and experience history (self via `ess.update_profile`, HR via `employees.update`).
- **Payroll:** `payroll_rule_packs` + `RulePackEngine` (contributions with ceilings/limits, professional-tax slabs,
  simplified progressive income tax with standard deduction/rebate/cess); one active pack per currency/date; preview;
  example templates labelled "verify". `JournalExporter` (balanced GL CSV; component `gl_account` + workspace defaults).
- **Recruitment:** pre-joining portal (`/t/{tenant}/joining/{token}`) opened on offer acceptance; details (encrypted)
  and documents copied into the employee on hire; candidate erasure and daily retention purge (`hrms:recruitment-retention`).
- **Performance:** per-cycle rating scales (2–10 labels), 360° feedback (request/give/decline, anonymous option,
  visible to the subject after completion), improvement plans with objectives, check-ins, sharing and acknowledgement.
- **Workflows v2:** parallel groups (same position), conditional steps on the instance context, escalation timers
  (hourly in `hrms:operations-tick`), approval delegation (`on_behalf_of_user_id`), bindings so leave requests and
  expense claims can follow a workflow (`WorkflowBindings`; classic approval lists link to the inbox).
- **Dashboard builder:** drag-and-drop ordering (Alpine, arrow fallback), widget widths, workspace default layout,
  reset.
- **Messaging:** `MessagingChannels` — SMS (Twilio / MSG91 / signed own-gateway webhook), WhatsApp (Twilio / Meta
  template), push (FCM HTTP v1 via service account); mirrors categorised in-app notifications to opted-in members;
  daily cap; delivery log. Settings → Integrations.
- **API & webhooks:** `POST/DELETE /auth/token` (MFA-aware), push devices, writes for expenses, timesheets, tickets,
  documents; signed webhooks from audit events with SSRF guard, retries (`hrms:webhooks-retry`) and auto-pause.
- **Security:** backup encryption (`BackupCrypto`, `hrms:backup-key`, `hrms:backup-decrypt`), authorisation matrix test,
  dependency audit (`.tools/dependency-audit.php`; 0 findings on 2026-12-12), CSP reporting + optional strict
  report-only policy.
- **Hindi:** every `lang/en` file has a `lang/hi` counterpart plus validation/passwords/pagination; `.tools/lang-parity.php`
  checks keys and placeholders (all 70 files ok).

## Phase 13 — delivered

- Backups (`App\Services\System\BackupService`): pure-PHP database dump (no mysqldump/shell; CREATE TABLE from the driver,
  chunked INSERTs, gzip) + zip of private storage, into `storage/app/backups` (`.htaccess` deny, outside web root).
  `hrms:backup [--no-files] [--prune]` scheduled daily (HRMS_BACKUP_TIME, default 01:30) with retention
  (HRMS_BACKUP_RETENTION_DAYS, default 14; newest of each kind always kept). Super Admin → System & backups: back up now,
  download (audited, private/no-store), delete. Restore is CLI-only and destructive: `hrms:backup-restore <file> --force`
  (statement parser handles quotes/semicolons inside values).
- Health (`App\Services\System\SystemHealth`, `hrms:doctor`, platform System page): PHP/extensions, APP_KEY, debug off,
  HTTPS URL, database, pending migrations, cron heartbeat (scheduled every minute), queue backlog, failed jobs, writable
  storage, recent backup, installer lock.
- Web installer (`/install`, `InstallController`): active only until `storage/app/installed.json` exists (or
  HRMS_INSTALLED=true). Boots on file session/cache, creates `.env` from `.env.example` with a fresh key; steps:
  requirements → database (connection test, `.env` write via `EnvWriter`, migrate + catalogue seed) → product name/URL/main
  domain/mail sender + first Super Admin (strong password) → lock file → next steps (cron line, SMTP, MFA, doctor).
  All installer routes return 404 afterwards. `RedirectToInstaller` sends every web page to `/install` before then.
- Release package: `hrms:package` builds `build/releases/hrms-<version>-<timestamp>.zip` (refuses if frontend assets are
  missing or dev dependencies are installed; excludes .env, tests, node_modules, .git, storage contents; adds an empty
  storage skeleton).
- DEPLOYMENT.md rewritten as the full Hostinger/cPanel guide (installer and SSH paths, cron, mail, domains, updates,
  backups, troubleshooting).

## Phase 12 — delivered

**Database:** `personal_access_tokens` with `tenant_id` (migration `2026_12_22_000100`).

- REST API v1 (`routes/api.php`, `App\Http\Controllers\Api\V1\ApiController`): Sanctum personal tokens bound to one
  workspace; `EnsureApiToken` checks workspace binding, active account + membership, `api.access` and read/write ability;
  JSON forced; 120 req/min per token. Endpoints: me, employees (scoped), leave balances/requests/apply, attendance
  today/punch, payslips, announcements, notifications (+ mark read), workflow approvals (+ decide). See API.md and
  docs/openapi.yaml. Token UI under Account menu → API tokens (max 10, expiry 7–365 days, shown once, revocable).
- ESS portal (`ess.portal`): greeting, today's attendance with punch, leave balances, to-dos (checklist tasks, documents
  to acknowledge, open surveys), latest payslip, pending requests, quick links. Self-service contact update
  (`ess.update_profile`): phone, personal email, address, emergency contacts — recorded in employee history; identity,
  bank and job fields stay with HR.
- MSS portal (`mss.portal`, scoped): team list with today's status (checked in / on leave), pending approval counts across
  leave, attendance corrections, expenses, timesheets, travel and workflows, probation ending in 30 days.
- Notification centre: bell with unread count in the header, list (all / unread), open (marks read, follows same-workspace
  links only), mark all read. Email preferences per category (requests / decisions / updates) enforced by a
  `NotificationSending` listener; in-app copies are always kept; security/account emails unaffected.
- PWA: per-workspace web manifest (branding name, colour, icon), `public/sw.js` (never caches pages or API data; caches
  `/build` assets; offline fallback page), registration only in secure contexts.
- Translations: `config('hrms.locales')` (English, Hindi). Members choose a language (Account menu → Language), overriding
  the workspace default. Hindi covers navigation, common words, portals and notifications; untranslated screens fall back
  to English (stated in the UI). RTL direction support already exists in the base layout.

## Phase 11 — delivered

**Database:** custom_fields, custom_field_values, workflows, workflow_steps, workflow_instances, workflow_actions, forms,
form_submissions, letter_templates, hr_letters, saved_reports, user_preferences (migration `2026_12_21_000100`).

- Custom fields (`company.custom_fields`): text, long text, number, date, dropdown, yes/no on employee records;
  required flag, visibility to the employee, ordering; validated on the employee form, shown on the profile, available
  in the report builder and as letter placeholders `{{custom.key}}`.
- Workflow engine (`App\Services\Workflow\WorkflowService`): ordered steps approved by reporting manager,
  department head, everyone with a role, or a named user; requester never approves their own request; steps with nobody
  to act fall back to `workflows.manage` holders; approvers notified per step, requester notified at the end; withdraw
  while pending; approvals inbox and history. Subjects register completion handlers (`WorkflowModule`).
- Forms: builder (repeatable fields, dropdown options, required), draft/published/closed, optional approval workflow,
  single or multiple submissions, submissions list with formula-safe CSV; fields lock once answers exist.
- HR letters: templates with placeholders (validated against the known list), requestable templates with optional
  approval, HR compose screen (rendered, editable text), numbered issue (LTR-YYYY-NNNNNN) stored as a snapshot,
  employee notification, branded PDF (DomPDF, logo embedded as data URI). Salary placeholder only resolves for issuers
  with payroll access.
- Reports (`reports.view` scope, `reports.export`, `reports.manage`): headcount by dimension, joiners/leavers with
  attrition, leave taken, attendance summary, payroll summary (needs payroll.view), learning completion; employee report
  builder with custom-field columns, filters, saved/shared reports, CSV. HR analytics dashboard (KPIs, 12-month trend,
  department and gender split) built with accessible HTML/CSS bars (no chart library).
- Dashboard personalisation: each member hides/reorders their dashboard cards (stored per user).

## Phase 10 — delivered

**Database:** 26 tables (migration `2026_12_20_000100`): assets, asset_assignments, documents, document_versions,
document_acknowledgements, ticket_categories, tickets, ticket_messages, announcements, announcement_reads, recognitions,
suggestions, surveys, survey_questions, survey_responses, survey_answers, grievances, grievance_notes,
disciplinary_cases, travel_requests, visitors, compliance_items, compliance_logs, succession_plans, successors,
headcount_plans. Shared `App\Support\Files\SecureFiles` (finfo type detection, Office ZIP part check, storage limit,
safe download headers). Hourly `hrms:operations-tick` (helpdesk SLA breaches + compliance reminders).

- Assets: register with unique tags, cost, warranty, location; assign (row-locked, current employees only, holder
  notified) → holder confirms receipt → return with condition (damaged/poor → maintenance); history; "assets with me".
- Documents: company documents/policies and employee documents (optionally hidden from the employee); versions;
  per-version acknowledgements with progress and pending list; expiry list (30 days); scope-checked access.
- Helpdesk: categories with SLA hours and default assignee; numbered tickets (HD-YYYY-NNNNNN), SLA = category hours ×
  priority factor; conversation with attachments, internal notes hidden from requester, first-response tracking,
  requester reply reopens; agent queue with overdue/unassigned counts; satisfaction rating on close; SLA breach flag.
- Announcements: audience everyone / departments / branches, scheduled publish, expiry, pinning, optional
  acknowledgement, read/ack stats, optional notification to the audience.
- Engagement: recognition wall with badges (recipient notified), upcoming birthdays/work anniversaries (14 days),
  most-recognised list; suggestion box (anonymous option stores no author) with status + response.
- Surveys: rating, eNPS, single/multiple choice, text; draft → open → closed; one response per person via HMAC
  (anonymous surveys never store the employee id); aggregate results hidden below 3 responses on anonymous surveys.
- Grievances: confidential cases (reporter + `grievances.manage` only, managers cannot see), every handler view
  audit-logged, internal vs shared notes, resolution required to resolve, numbered GRV-….
- Disciplinary: cases in `disciplinary.view/manage` scope (never own), hearing, outcome, explicit sharing with the
  employee, employee acknowledgement + written response. UI disclaimer (not legal advice).
- Travel: request (advance ≤ estimate) → manager approval (scope, not own) → advance paid → settlement with actual
  cost and balance to recover/pay.
- Visitors: daily front-desk log, host pre-registration (own visitors only), walk-ins, check-in with badge (host
  notified), check-out, cancel.
- Compliance calendar: the company's own obligations with owners, recurrence, reminders, completion with evidence
  (rolls forward), plus policy acknowledgement rates. Explicit disclaimer: tracks what the company enters, no legal claims.
- Succession: critical roles, incumbent, risk/impact, successors with readiness and development notes, last
  performance rating, roles without a ready-now successor.
- Workforce planning: headcount/budget lines per period and department vs current headcount, open positions and
  requisitions.

## Phase 9 — delivered

**Database:** `review_cycles`, `performance_reviews`, `goals`, `goal_check_ins`, `projects`, `project_members`, `tasks`,
`task_comments`, `timesheets`, `timesheet_entries`, `courses`, `course_assignments`, `training_sessions`,
`training_attendees` (migration `2026_12_19_000100`). Generic `App\Notifications\InfoNotification` (text in
`lang/en/info_mail.php`) for "you were assigned …" messages.

- Performance: cycles draft → active → closed. Launch creates one review per current employee (optionally one
  department) with the reporting manager as reviewer. Self-review (optional per cycle) → manager review (assigned
  reviewer or `performance.review` in scope; never one's own) → employee acknowledgement. The subject sees the
  manager's assessment only once complete. Rating distribution per cycle. Permissions `performance.self/view/review/manage`.
- Goals/OKRs: own goals (`goals.self`), goals for others in scope (`goals.manage`), view (`goals.view`); start →
  target (decreasing targets supported), weights, parent alignment, cycle link, check-ins with status history,
  auto-complete at target, weighted overall progress.
- Tasks: personal or project tasks, subtasks, priorities, due dates, estimates, comments, status flow
  todo → in progress → review → done. Visibility: assignee, creator, project members, `tasks.view` scope.
  Assignment: self, project members, or `tasks.manage` scope (assignee notified).
- Projects: code (unique per workspace), client, manager, members, billable flag, hour budget; Kanban board;
  logged hours vs budget. Projects without members are open to all for time logging.
- Timesheets: weekly grid (Mon–Sun), hours as 7.5 / 7:30 / 45m, max 24 h/day, only active accessible projects,
  tasks must belong to the project; draft → submitted (manager notified) → approved / returned with note (editable
  again). Time report by employee × project (submitted + approved, billable, approved hours) with formula-safe CSV.
- Learning: courses (content text and/or https link, duration, mandatory, self-enrol, certification validity),
  assignment to people / department / everyone with due dates (notified), self-paced progress, completion with
  optional score, expiry tracking, overdue filter.
- Training: sessions (on-site/online, capacity with row lock, open or invite-only), self-registration and
  cancellation, HR enrolment, attendance marking (attending completes the linked course), attendee feedback and
  average rating.

## Phase 8 — delivered

**Database:** `job_requisitions`, `job_openings`, `candidates`, `job_applications`, `application_events`,
`interviews`, `job_offers`, `checklist_templates`, `checklist_template_items`, `employee_checklists`,
`employee_checklist_tasks`, `resignations`, `exit_interviews`, `final_settlements` (migration `2026_12_18_000100`).

- Requisitions: managers raise (`recruitment.requisition`), HR approves (`recruitment.approve`, no self-approval),
  approved requisitions pre-fill a job opening.
- Job openings: draft → open → closed, unique slug per workspace, optional salary band shown publicly, close date.
- Public branded career page `/t/{slug}/careers` (no sign-in, module-gated): list, detail, application with
  résumé (PDF/DOC/DOCX, content-sniffed, private storage, counted against storage limits), consent checkbox
  (stored `consent_at`), honeypot and throttling. One application per candidate per job.
- Pipeline board per opening (applied → screening → interview → offer → hired / rejected / withdrawn), stage moves
  with reasons, notes with ratings, timeline of events, interviews with a panel (notified) and feedback.
- Offers: draft → sent (emailed single-use 48-char token, SHA-256 stored) → accepted / declined / expired / withdrawn.
  Candidate responds on a public page. "Convert to employee" creates a probation employee from the accepted
  offer and starts the default onboarding checklist.
- Checklists: templates per type with assignee (HR/manager/employee/IT/finance) and due offsets; checklists per
  employee; completion rules (employees their own tasks, managers their reports' manager tasks, HR all).
  "My tasks & requests" page for self-service.
- Resignations: employee submits (manager notified), withdraws while pending; HR accepts (agreed last day →
  employee notice status + default offboarding checklist) or rejects; scope-checked, no self-decision.
- Exit: exit interview (reason, ratings, rejoin); full & final settlement pre-filled from final-month salary,
  leave encashment, pending reimbursements and outstanding loans — editable lines, draft → approved → paid
  (paying closes loans and settles reimbursements). **Not a statutory calculation** (UI says so).

## Phase 7 — delivered

**Database:** `salary_components`, `employee_salaries`, `payroll_runs`, `payslips`, `payroll_adjustments`,
`expense_categories`, `expense_claims`, `expense_items`, `reimbursements`, `loans`, `loan_repayments`,
`benefit_plans`, `benefit_enrollments` (migration `2026_12_17_000100`). Models are generated from a
JSON spec by `scratchpad/genmodels.py`-style code (plain Eloquent, `BelongsToTenant`).

- Salary components: earning / deduction / employer contribution; fixed, % of basic, % of gross;
  one basic; taxable and prorate flags. **No statutory rule pack** — tax is configured as a deduction (UI disclaimer).
- `SalaryService`: effective-dated revisions with a snapshotted breakdown (amounts never written to the audit log).
- `PayrollService`: run per month+currency, process (re-processable) → approve (`payroll.approve`, locks)
  → paid (loan repayments recorded, reimbursements settled, payslip notifications without amounts) or
  cancel (releases scheduled reimbursements/adjustments). Payable days = employed working days − LOP
  (approved unpaid leave incl. halves + absences/half days when `payroll.lop_from_absence`, default on).
  Prorated components scale by payable ÷ month working days (bcmath). Adjustments, reimbursements,
  loan EMIs and benefit contributions flow in automatically. Bank transfer CSV (formula-safe). Payslip PDF.
- Payslips: employees see their own only after release; others need `payroll.view` within scope.
- Expenses: multi-item claims with receipts (content-sniffed, private storage, authorised download),
  category limits and required receipts (all-or-nothing), submit → manager approval (no self-approval)
  → reimbursement (pay directly or automatically through the next payroll).
- Loans/advances: request → approve with flat interest, EMI and first deduction month → payroll
  recovery or manual repayment; auto-close at zero.
- Benefits: plans with employee/employer monthly contributions, self-enrolment, admin enrolment, end dates.

## Phase 6 — delivered

**Database:** `holiday_calendars`, `holidays`, `shifts`, `shift_assignments`, `attendance_records`,
`attendance_regularizations`, `leave_types`, `leave_balances`, `leave_requests` (migration
`2026_12_16_000100`) and Laravel `notifications` with `tenant_id` (`2026_12_16_000200`).

- `WorkCalendar`: employee time zone (branch → company), shift for a date (assignment → default
  shift), weekly offs, branch or default holiday calendar, working dates.
- `AttendanceService`: web punch in/out (toggle, IP stored), night-shift work-date logic, late /
  early exit / worked / overtime / status from the shift, manual HR entry, regularisation request →
  manager decision (updates the record, source "regularized"), nightly `hrms:attendance-close`
  (absent / holiday / weekly off / on leave; idempotent; per-tenant `attendance.rules.auto_mark_absent`).
  **Instants are converted to the app time zone before assignment** (the datetime cast does not convert).
- `LeaveService`: leave year aligned to the company's financial-year month, balances created lazily
  (joiner proration, carry-forward with cap), monthly accrual, availability = credited − used − pending,
  working-day counting with half days, rules (gender, half days, notice, max consecutive, overlap,
  single leave year, balance unless negative allowed), approve/reject with record-scope check and no
  self-approval, cancel (own pending; HR cancels approved → balance restored), audited adjustments.
- HR policy handlers: leave categories → leave types, shift structures → shifts, attendance rules →
  settings + default holiday calendar.
- UI: My attendance (punch card, month calendar, history, corrections), team daily view with HR
  correction, approvals, monthly CSV; shifts (CRUD, night detection, bulk/department assignment with
  effective dating); holiday calendars (branch calendars, copy, optional holidays); My leave
  (balances, apply, cancel), leave approvals (balance after approval), all requests + apply on behalf,
  leave types, balances matrix with adjustments.
- Notifications: `RequestSubmittedNotification` / `RequestDecidedNotification` (mail + in-app,
  tenant-stamped via `TenantDatabaseChannel`), reused by later modules (`hr_mail.php` types).
- Dashboard widgets: My day (punch + balances), Waiting for you (pending approvals, on leave today).

## Phase 5 — delivered

**Database:** `branches`, `cost_centres`, `departments` (tree), `designations`, `grades` (salary band),
`employees` (encrypted national/tax/bank fields, photo on private disk), `employee_histories`
(append-only) — migration `2026_12_15_000100`.

- Organisation: one config-driven controller/views for the 5 structure types (unique codes per
  tenant, department cycle prevention, delete blocked while in use, head office, branch limit).
- `HrPolicyApplier`: the onboarding HR-policy snapshot now creates departments, designations and
  employee categories at provisioning (idempotent; "Apply HR policy template" button for later parts).
  Modules register handlers for their parts (leave/shift/attendance in Phase 6).
- `RecordScope`: record-level visibility from data scopes (own / team = direct+indirect reports /
  department incl. sub-departments / branch / all) — used by list, show, edit, export, org chart, widgets.
- Employees: directory with filters, create (auto code `EMP-0001`, prefix setting `employees.code_prefix`),
  profile, edit with effective-dated history for job changes, reporting-loop prevention, lifecycle
  (confirm probation, notice, exit → portal access suspended, rehire), portal invitation (Employee
  role, account linking), photo upload (content-sniffed), sensitive fields only with `employees.sensitive`
  (masked; blank keeps value), CSV import (all-or-nothing, matches names/codes, managers by code),
  CSV export (formula-injection safe), org chart, "My profile".
- Limits: `max_employees` and `max_branches` counters registered with `Entitlements`.
- Dashboard widget registry (`App\Support\Dashboard\Widgets`); People widget (headcount, probation,
  notice, joiners, leavers, by department, birthdays) respecting data scope.

## Phase 4 — delivered

**Database:** `number_sequences`, `plans`, `tax_rates`, `coupons`, `subscriptions`, `invoices`,
`invoice_items`, `payments`, `payment_gateway_events`, `payment_checkouts` (migration `2026_12_14_000100`).

- Plans: 5 billing models × 4 intervals, base/per-employee/module prices, setup fee, trial and grace
  days, limits, modules, feature flags; prices snapshotted on subscriptions.
- `SubscriptionService`: subscribe (trial or paid), change plan (upgrade = immediate prorated invoice;
  downgrade = scheduled at period end; interval change = new period with credit), cancel now/at
  period end, resume, extend trial, renew (scheduled downgrade applied, per-employee seats recounted),
  daily `runLifecycle()` (trial conversion, renewal, past due → expire after grace, reminders 7/3/1)
  — idempotent; `hrms:billing-run` scheduled daily 02:00.
- `Entitlements`: plan → module sync (manual overrides preserved), limits (tenant override → plan →
  unlimited), usage counters, feature flags. Enforced now: administrators (invite/role change),
  storage (branding uploads), custom domains, white-label company branding.
- `InvoiceService`: create/issue (gap-free `INV-YYYY-000001`), coupons, tax snapshot (exclusive or
  inclusive), void, record payments (partial/full, receipts `RCT-…`), settlement reinstates
  past-due/expired subscriptions. PDF via DomPDF (`InvoicePdf`).
- Gateways (`GatewayRegistry`): Razorpay, Stripe, PayPal; HMAC/timestamp/API verification;
  idempotent `payment_gateway_events`; amount + currency must match the checkout; failed events retried.
- `EnforceSubscriptionAccess` (`subscription` middleware on tenant routes): expired workspaces are
  read-only (or billing-only via `BILLING_EXPIRED_ACCESS`); billing/account/logout always reachable.
- UI: platform Plans, Billing settings (coupons, tax rates, gateway status), Invoices (list, create,
  detail, record payment, void, PDF), Webhook log, workspace Subscription tab, dashboard commercial
  KPIs; company Billing page and invoice page with online payment.

## Test results (last run 2026-12-12)

**OK: 403 tests** (SQLite in-memory). Phase 14 added 28 (Time/AttendancePolicyTest 4, Hr/OrganisationExtensionsTest 4,
Payroll/RulePackTest 3, Talent/PrejoinTest 2, Growth/FeedbackPipTest 2, Customisation/AdvancedWorkflowTest 3,
Portals/IntegrationsApiTest 4, Security/AuthorizationMatrixTest 3, System/SystemTest +2, SecurityHeadersTest +1).
Previously 375 tests, 3570 assertions. Phase 13 added 7 (System/SystemTest). One earlier full run showed a single intermittent failure that did not reproduce on re-runs; two date-boundary tests were pinned to fixed times. Phase 12 added 6 (Portals/ApiAndPortalsTest). Phase 11 added 7 (Customisation/CustomisationTest). Phase 10 added 14 (Operations/WorkplaceTest 5, Operations/EngagementRelationsTest 4, Operations/TravelPlanningTest 5). Phase 9 added 13 (Growth/PerformanceGoalTest 4, Growth/WorkTest 5, Growth/LearningTest 4). Phase 8 added 12 (Talent/RecruitmentTest 7, Talent/LifecycleTest 5). Phase 7 added 7 (Payroll/PayrollTest 4 incl. a full payroll cycle, Payroll/ExpenseLoanBenefitTest 3). Phase 6 added 15 (Time/LeaveTest 7, Time/AttendanceTest 8). Phase 5 added 15 (Hr/OrganizationTest 4, Hr/EmployeeTest 11). Phase 4 added 45: Unit/MoneyAndPricingTest (8),
Billing/SubscriptionLifecycleTest (9), EntitlementsTest (8), InvoiceAndPaymentTest (7),
GatewayWebhookTest (6), PlanManagementTest (6), BillingPagesRenderTest (1).

## Unresolved / carried forward

1. **MySQL verification pending.** Run migrations + suite against MySQL 8 / MariaDB 10.6 before deploying.
2. **Browser QA pending** (Alpine interactions not exercised in a real browser).
3. CSP includes `'unsafe-eval'` (Alpine, bundled by Livewire 3.8 without a CSP build). Reporting and an optional strict
   report-only policy exist; removing it requires the Alpine CSP build and rewriting ~35 views' inline expressions.
4. Gateways tested against faked HTTP only; real sandbox credentials needed to verify end-to-end.
5. Commercial KPIs are per currency (no FX conversion).
6. Unused proration credit beyond the new charge isn't carried forward (downgrades are scheduled, so
   this only affects interval changes to a cheaper plan).
7. Platform roles are the 3 templates (no custom platform role editor).
8. Remember-me, email change/re-verification: not built.
9. Git: no commits have been made.
10. Backups are encrypted only when `HRMS_BACKUP_KEY` is set; keep the key and copies off the server.
12. SMS / WhatsApp / FCM providers are tested against faked HTTP only; real provider accounts are needed end-to-end.
13. Rule-pack templates are examples, not verified statutory values; each company must verify its own rules.
14. Hindi translation was machine-assisted and parity-checked, but not reviewed by a native HR-domain proofreader.
11. The web installer was tested on SQLite in the test suite only; its MySQL path is the same code but has not been run against a real MySQL server.

## Not built

Everything on the former "Not built" list was implemented in Phase 14. Remaining known gaps are listed under
"Unresolved / carried forward" above (strict CSP without `'unsafe-eval'`, real MySQL/browser/provider verification,
remember-me, email change, custom platform roles).
