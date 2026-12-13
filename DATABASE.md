# Database

Target engines: **MySQL 8.0+ / MariaDB 10.6+** (production) and SQLite (automated tests).
Migrations use only portable schema-builder features.

Conventions:
- `id` BIGINT auto-increment PK. Externally visible records also get a `public_id` ULID, so
  URLs and files never expose sequential ids.
- Every tenant-owned table has `tenant_id` (FK → `tenants`, cascade on delete). Its unique
  constraints include `tenant_id` (e.g. `UNIQUE(tenant_id, employee_code)`), and composite
  indexes start with `tenant_id`.
- Money is `DECIMAL(15,2)`; rates are `DECIMAL(9,4)`; no floats.
- Timestamps are stored in UTC and displayed in the tenant's or user's timezone.
- Secrets (MFA secrets, recovery codes, later bank account numbers and national IDs) use
  Laravel `encrypted` casts (AES-256-CBC with APP_KEY).

---

## Implemented schema (Phases 1–3)

```mermaid
erDiagram
    industries ||--o{ tenants : "template for"
    industries ||--o{ industries : "cloned_from"
    tenants ||--o{ tenant_domains : has
    tenants ||--o{ tenant_settings : has
    tenants ||--|| tenant_branding : has
    tenants ||--o{ tenant_memberships : has
    tenants ||--o{ tenant_invitations : has
    tenants ||--o{ tenant_modules : "entitled to"
    tenants ||--o{ roles : "owns (guard=tenant)"
    tenants ||--o{ audit_logs : "scoped"
    users ||--o{ tenant_memberships : "joins tenants via"
    tenant_memberships ||--o{ tenant_invitations : "invited by"
    tenant_memberships }o--o{ roles : membership_roles
    modules ||--o{ tenant_modules : "module_key"
    roles }o--o{ permissions : "role_permissions (scope)"
    platform_admins }o--o{ roles : "platform_admin_roles (guard=platform)"
    tenants ||--o{ login_events : "scoped (nullable)"
    tenants ||--o{ support_access_grants : "approves"
    platform_admins ||--o{ support_access_grants : "requests"

    tenants {
        bigint id PK
        ulid public_id UK
        string slug UK
        string name
        bigint industry_id FK
        string status "pending|trial|active|suspended|expired|archived"
        string timezone
        string locale
        string currency
        int max_employees "NULL = from plan"
        timestamp trial_ends_at
    }
    tenant_domains {
        bigint tenant_id FK
        string domain UK
        string type "subdomain|custom"
        string status "pending|verified|active|failed|disabled"
        string verification_token
        timestamp verified_at
    }
    tenant_branding {
        bigint tenant_id FK,UK
        string primary_color "#RRGGBB validated"
        json terminology
        json tenant_editable_fields
        bool show_powered_by
    }
    tenant_memberships {
        bigint tenant_id FK
        bigint user_id FK
        string status "invited|active|suspended|revoked"
        bool is_owner
    }
    tenant_invitations {
        bigint tenant_id FK
        bigint membership_id FK
        string token_hash UK "sha256"
        timestamp expires_at
        timestamp accepted_at
    }
    users {
        bigint id PK
        ulid public_id UK
        string email UK
        text mfa_secret "encrypted"
        bigint mfa_last_used_step "TOTP replay guard"
        smallint failed_login_attempts
        timestamp locked_until
    }
    platform_admins {
        bigint id PK
        string email UK
        text mfa_secret "encrypted"
    }
    roles {
        bigint tenant_id FK "NULL only for guard=platform"
        string guard "platform|tenant"
        string key
        bool is_system
        timestamp permissions_synced_at
    }
    permissions {
        string key
        string guard
        string module_key
        bool supports_scope
    }
    modules {
        string key UK
        json dependencies
        bool is_core
        bool is_available
    }
    tenant_modules {
        bigint tenant_id FK
        string module_key FK
        bool is_enabled
        string source "plan|override|template"
    }
    audit_logs {
        bigint tenant_id FK "NULL = platform event"
        string actor_type
        bigint actor_id
        string event
        json old_values "redacted"
        json new_values "redacted"
    }
```

### Table reference

| Table | Tenant-owned | Key constraints / indexes | Notes |
|---|---|---|---|
| `users` | no (global identity) | `UNIQUE(email)`, `UNIQUE(public_id)` | Access to tenants only via memberships |
| `platform_admins` | no | `UNIQUE(email)` | Separate guard `platform` |
| `password_reset_tokens` / `platform_password_reset_tokens` | no | PK email | Separate brokers |
| `sessions` | no | `INDEX(user_id)`, `INDEX(platform_admin_id)` | Written by `HrmsDatabaseSessionHandler`: `user_id` = web guard, `platform_admin_id` = platform guard (Phase 2 replaced the earlier `guard` column) |
| `support_access_grants` | yes | `INDEX(tenant_id,status)`, `INDEX(platform_admin_id,status,expires_at)` | pending → approved/denied → revoked; active while `approved` and `expires_at` is in the future |
| `login_events` | yes (nullable) | `INDEX(guard,account_id,created_at)`, `INDEX(tenant_id,created_at)`, `INDEX(event,created_at)` | Sign-in history and security events; `device_hash` = sha256(user agent); append-only |
| `industries` | no | `UNIQUE(key)` | `config` JSON = template payload |
| `tenants` | root | `UNIQUE(slug)`, `UNIQUE(public_id)`, `INDEX(status)` | |
| `tenant_domains` | yes | `UNIQUE(domain)`, `INDEX(tenant_id,status)` | Routable only when `status=active` and `verified_at` is set |
| `tenant_settings` | yes | `UNIQUE(tenant_id,group,key)` | Industry template snapshot stored here |
| `tenant_branding` | yes | `UNIQUE(tenant_id)` | |
| `tenant_memberships` | yes | `UNIQUE(tenant_id,user_id)`, `INDEX(user_id,status)` | |
| `tenant_invitations` | yes | `UNIQUE(token_hash)`, `INDEX(tenant_id,email)` | Raw token never stored |
| `modules` | no | `UNIQUE(key)` | |
| `tenant_modules` | yes | `UNIQUE(tenant_id,module_key)`, FK `module_key → modules.key` | Disabling never deletes module data |
| `permissions` | no | `UNIQUE(guard,key)` | |
| `roles` | yes (tenant) / no (platform) | `UNIQUE(tenant_id,guard,key)` | |
| `role_permissions` | via role | PK `(role_id,permission_id)` | `scope` own/team/department/branch/all |
| `membership_roles` | via membership | PK `(membership_id,role_id)` | Role must belong to the membership's tenant (enforced in services) |
| `platform_admin_roles` | no | PK `(platform_admin_id,role_id)` | Relation constrained to `guard=platform` |
| `audit_logs` | yes (nullable) | `INDEX(tenant_id,created_at)`, `INDEX(auditable_type,auditable_id)`, `INDEX(actor_type,actor_id)`, `INDEX(event)` | Model blocks update and delete |
| `cache`, `jobs`, `job_batches`, `failed_jobs` | no | Laravel defaults | Database drivers for shared hosting |
| `personal_access_tokens` | no | Sanctum | Added with the API phase |

---

## Implemented schema (Phases 4–13)

All tables below are tenant-owned (`tenant_id`, `BelongsToTenant` global scope, fail-closed) unless noted. Money is
stored as integer minor units with an ISO currency code.

| Phase | Migration | Tables |
|---|---|---|
| 4 | `2026_12_14_000100` | `number_sequences` (platform), `plans`, `tax_rates`, `coupons`, `subscriptions`, `invoices`, `invoice_items`, `payments`, `payment_gateway_events` (idempotency), `payment_checkouts` |
| 5 | `2026_12_15_000100` | `branches`, `cost_centres`, `departments` (tree, `head_employee_id`), `designations`, `grades`, `employees` (encrypted identity/bank fields), `employee_histories` (append-only) |
| 6 | `2026_12_16_000100/200` | `holiday_calendars`, `holidays`, `shifts`, `shift_assignments`, `attendance_records`, `attendance_regularizations`, `leave_types`, `leave_balances`, `leave_requests`, `notifications` (with `tenant_id`) |
| 7 | `2026_12_17_000100` | `salary_components`, `employee_salaries`, `payroll_runs`, `payslips`, `payroll_adjustments`, `expense_categories`, `expense_claims`, `expense_items`, `reimbursements`, `loans`, `loan_repayments`, `benefit_plans`, `benefit_enrollments` |
| 8 | `2026_12_18_000100` | `job_requisitions`, `job_openings`, `candidates`, `job_applications`, `application_events`, `interviews`, `job_offers`, `checklist_templates`, `checklist_template_items`, `employee_checklists`, `employee_checklist_tasks`, `resignations`, `exit_interviews`, `final_settlements` |
| 9 | `2026_12_19_000100` | `review_cycles`, `performance_reviews`, `goals`, `goal_check_ins`, `projects`, `project_members`, `tasks`, `task_comments`, `timesheets`, `timesheet_entries`, `courses`, `course_assignments`, `training_sessions`, `training_attendees` |
| 10 | `2026_12_20_000100` | `assets`, `asset_assignments`, `documents`, `document_versions`, `document_acknowledgements`, `ticket_categories`, `tickets`, `ticket_messages`, `announcements`, `announcement_reads`, `recognitions`, `suggestions`, `surveys`, `survey_questions`, `survey_responses`, `survey_answers`, `grievances`, `grievance_notes`, `disciplinary_cases`, `travel_requests`, `visitors`, `compliance_items`, `compliance_logs`, `succession_plans`, `successors`, `headcount_plans` |
| 11 | `2026_12_21_000100` | `custom_fields`, `custom_field_values`, `workflows`, `workflow_steps`, `workflow_instances` (morph subject), `workflow_actions`, `forms`, `form_submissions`, `letter_templates`, `hr_letters`, `saved_reports`, `user_preferences` |
| 12 | `2026_12_22_000100` | `personal_access_tokens` (Sanctum, plus `tenant_id`) |
| 13 | — | No tables: backups are files in `storage/app/backups`; installation state is `storage/app/installed.json` |
| 14 | `2026_12_23_000100` | `attendance_sites` (IP ranges, geofence, encrypted QR secret), `attendance_imports`, `legal_entities`, `business_units`, `employee_educations`, `employee_experiences`; punch method/location columns on `attendance_records`; `legal_entity_id`, `business_unit_id` on `employees` |
| 14 | `2026_12_23_000200` | `payroll_rule_packs` (rules JSON, one active per currency/date); `gl_account` on `salary_components` |
| 14 | `2026_12_23_000300` | `prejoin_documents`; pre-joining token hash / expiry / encrypted data on `job_offers`; `anonymized_at` on `candidates` |
| 14 | `2026_12_23_000400` | `review_feedback`, `improvement_plans`, `improvement_plan_objectives`, `improvement_plan_checkins`; `rating_scale`, `feedback_enabled`, `feedback_anonymous` on `review_cycles` |
| 14 | `2026_12_23_000500` | `approval_delegations`; `condition`, `escalate_after_hours`, `escalate_to_role_key` on `workflow_steps`; `context`, `step_started_at`, `escalated_at` on `workflow_instances`; `workflow_step_id`, `on_behalf_of_user_id` on `workflow_actions` |
| 14 | `2026_12_23_000600` | `push_devices` (encrypted token), `notification_deliveries` (masked recipient), `webhooks` (encrypted secret), `webhook_deliveries` (retry state) |

```mermaid
erDiagram
    tenants ||--o{ subscriptions : has
    plans ||--o{ subscriptions : prices
    subscriptions ||--o{ invoices : bills
    invoices ||--o{ payments : "paid by"
    departments ||--o{ employees : employs
    employees ||--o{ employees : "reports to"
    employees ||--o{ attendance_records : punches
    employees ||--o{ leave_requests : applies
    payroll_runs ||--o{ payslips : contains
    job_openings ||--o{ job_applications : receives
    candidates ||--o{ job_applications : submits
    job_applications ||--o{ job_offers : offers
    review_cycles ||--o{ performance_reviews : runs
    projects ||--o{ tasks : contains
    timesheets ||--o{ timesheet_entries : lines
    assets ||--o{ asset_assignments : assigned
    documents ||--o{ document_versions : versions
    tickets ||--o{ ticket_messages : thread
    workflows ||--o{ workflow_steps : defines
    workflows ||--o{ workflow_instances : runs
    workflow_instances ||--o{ workflow_actions : records
    forms ||--o{ form_submissions : receives
    custom_fields ||--o{ custom_field_values : stores
    letter_templates ||--o{ hr_letters : issues
```

Critical financial and approval operations (payroll lock, leave debit, payment record, asset assignment, training
capacity, workflow transitions) run inside DB transactions with row locks (`lockForUpdate`). Gap-free document
numbers (invoices, tickets, grievances, disciplinary, travel, letters) come from `number_sequences` inside the same
transaction.
