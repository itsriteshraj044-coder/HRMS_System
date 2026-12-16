# REST API (v1)

Status: **implemented in Phase 12** (Sanctum 4 personal access tokens). OpenAPI 3.1 description: [`docs/openapi.yaml`](docs/openapi.yaml).

## Authentication

1. A member opens **Account menu → API tokens** (`/t/{tenant}/account/api-tokens`) and creates a token
   (read-only or read + write; expires after 7, 30, 90 or 365 days). The plain token is shown **once**.
   Apps can instead call `POST /auth/token` with `email`, `password`, `device_name`, optional `access` (`read`|`write`,
   default write). Accounts still using an administrator-set temporary password get a `403` with
   `"password_change_required": true` until the person signs in on the web and chooses their own password. Tokens issued this way expire after 90 days; `DELETE /auth/token`
   revokes the current one. Sign-in attempts are limited to 10 per minute and follow the web lockout rules.
2. Send it as `Authorization: Bearer <token>`. All responses are JSON (`Accept` is forced to JSON).

Rules enforced on every request (`EnsureApiToken`, alias `api.token`):

- A token is bound to the workspace it was created in (`personal_access_tokens.tenant_id`). Using it under
  another workspace slug returns `401`.
- The user account and the workspace membership must be active; suspending a member stops their tokens.
- The member must hold `api.access` (granted to employees by default; admins inherit it).
- Write endpoints need the token's `write` ability (`403` otherwise).
- Requests then run with exactly the member's permissions, record scopes and enabled modules — the same
  checks as the web app. Encrypted identity and bank fields are never returned.
- Rate limit: 120 requests per minute per token (`throttle:api`).
- Up to 10 tokens per member per workspace; tokens can be revoked at any time.

Base URL: `https://<host>/api/v1/t/{tenant}`. On a mapped tenant domain the same path is used
(`/api/...` is passed through without rewriting).

## Response envelope

```json
{ "data": { }, "meta": { "page": 1, "per_page": 25, "total": 120, "last_page": 5 } }
```

Errors: `401 {"message": …}` (token/membership), `403` (permission, module, read-only token), `404`
(not found or outside your scope), `422` (Laravel validation: `{"message": …, "errors": {"field": […]}}`).

## Endpoints

| Method | Path | Ability | Notes |
|---|---|---|---|
| GET | `/me` | read | User, workspace, linked employee, token abilities |
| GET | `/employees?q=&status=all&per_page=` | read | Needs `employees.view`; limited to your record scope; paginated |
| GET | `/employees/{public_id}` | read | 404 outside your scope |
| GET | `/leave/balances` | read | Leave module; available days per type for the current leave year |
| GET | `/leave/requests` | read | Your last 100 requests |
| POST | `/leave/requests` | write | `leave_type_id, start_date, end_date, start_half?, end_half?, reason?` — same rules as the web form |
| GET | `/attendance/today` | read | Today's record in the workspace time zone |
| POST | `/attendance/punch` | write | Check in / check out (needs `attendance.punch`) |
| GET | `/payslips` | read | Your released payslips (amounts in minor units) |
| GET | `/announcements` | read | Announcements for your audience |
| GET | `/notifications` | read | Last 50 in-app notifications in this workspace + unread count |
| POST | `/notifications/read` | write | `ids?: string[]` (empty = all) |
| GET | `/approvals` | read | Workflow requests waiting for you |
| POST | `/approvals/{id}` | write | `decision: approve|reject`, `comment` (required to reject) |
| POST | `/auth/token` | — | Sign in (see Authentication) |
| DELETE | `/auth/token` | read | Revoke the token used for the call (and its push devices) |
| POST | `/devices` | read | Register a push token: `token`, `platform: android|ios|web` |
| DELETE | `/devices` | read | Remove a push token: `token` |
| GET | `/expense-categories` | read | Active categories with receipt rule and limit |
| GET | `/expenses` | read | Your last 50 claims |
| POST | `/expenses` | write | `title, currency, submit?, items[]: {expense_category_id, spent_on, description, amount, receipt?}` (multipart for receipts) |
| GET | `/timesheet?week=YYYY-MM-DD` | read | Your sheet for that week, entries and allowed projects |
| POST | `/timesheet` | write | `week, submit?, rows[]: {project_id?, task_id?, description?, hours[7]}` |
| GET | `/tickets` | read | Your helpdesk tickets |
| POST | `/tickets` | write | `subject, description, ticket_category_id?, priority?, attachment?` |
| POST | `/tickets/{public_id}/reply` | write | `body, attachment?` (requester only) |
| GET | `/documents` | read | Documents shared with you (and company documents when you hold `documents.view`) |
| POST | `/documents` | write | Needs `documents.manage`: `title, category, file, employee_id? (public id), visible_to_employee?, requires_acknowledgement?` |
| POST | `/documents/{public_id}/acknowledge` | write | Acknowledge a document |

Money values are integers in the currency's minor unit (e.g. paise) plus an ISO `currency` code.

## Example

```bash
curl -H "Authorization: Bearer hrms_xxx" https://hr.example.com/api/v1/t/acme/leave/balances
```

## Webhooks

Configured under **Settings → Integrations** (company settings permission). Events: `employee.created|updated|deleted`,
`leave.requested|approved|rejected|cancelled`, `expense.submitted|approved|rejected`, `payroll.processed|approved|paid`,
`recruitment.hired`, `document.uploaded`, `workflow.approved|rejected` (or all). Each delivery is a `POST` with JSON:

```json
{ "event": "leave.approved", "occurred_at": "2027-01-05T10:00:00+05:30", "data": { "type": "leave_request", "id": 42 }, "delivery_id": "uuid" }
```

Headers: `X-HRMS-Event`, `X-HRMS-Delivery`, `X-HRMS-Signature: t=<unix>,v1=<hex>` where `v1 = HMAC-SHA256(secret, t + "." + body)`.
Reject requests whose `t` is older than a few minutes. Payloads carry identifiers only — fetch details with the API.
Non-2xx responses are retried with exponential back-off (6 attempts); after 20 consecutive failures the webhook is paused.
