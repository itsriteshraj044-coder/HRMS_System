# Security

## Implemented controls

### Tenant isolation (Phase 1)

| Control | Implementation | Test |
|---|---|---|
| Reads | `TenantScope` filters every tenant-owned model and **throws** without context | `TenantIsolationTest` |
| Writes | `BelongsToTenant` stamps `tenant_id`, rejects foreign ids, forbids reassignment | `TenantIsolationTest` |
| Tenant resolution | Only from verified, active domains or the URL slug, never from request input | `TenantRoutingTest` |
| Host header spoofing | Unknown hosts → 404 before routing | `TenantRoutingTest` |
| Domain ↔ tenant binding | A tenant domain can't address another tenant's slug or the platform panel | `TenantRoutingTest`, `PlatformAuthTest` |
| Middleware order | `IdentifyTenant` runs before authentication and route-model binding (fixed in Phase 2) | `TenantLoginTest`, `RoleManagementTest` |
| Module entitlement | `module:` middleware blocks direct URL/API access | `TenantRoutingTest` |
| Jobs | `TenantAware` restores the dispatch tenant; tenantless jobs fail | `TenantAwareJobTest` |
| Files | Private disk, ULID partitions, traversal checks; `storage/{path}` serving disabled | `BrandingSafetyTest` |
| Branding injection | Field whitelist, `#RRGGBB` colours, markup stripped, http(s) URLs, re-validated on output | `BrandingSafetyTest` |

### Authentication (Phase 2)

| Control | Implementation | Test |
|---|---|---|
| Identity separation | `users` (guard `web`) vs `platform_admins` (guard `platform`) | `PlatformAuthTest` |
| Tenant-bound sessions | A web login is bound to one tenant (`hrms.auth_tenant_id`); other tenants require their own sign-in | `TenantLoginTest` |
| Membership enforcement | `tenant.member` re-checks active membership and account on every request | `TenantLoginTest`, `MemberManagementTest` |
| No enumeration | Identical errors for unknown email, wrong password, inactive account and missing membership; dummy hash equalises timing | `TenantLoginTest` |
| Rate limiting | Per email+IP+tenant (5/min), per IP (20/min) | `LockoutTest` |
| Account lockout | 5 failed passwords → 15 min lock, security event (no email is sent) | `LockoutTest` |
| Password policy | ≥12 chars, mixed case, number, symbol; optional HIBP k-anonymity check | `MemberManagementTest`, `SessionManagementTest` |
| Password hashing | bcrypt via Laravel `hashed` cast, rehash on login when needed | — |
| Temporary passwords | No email or links: administrators set a temporary password (new member/owner/staff, or reset); `password_changed_at = NULL` forces a change before anything else (web) and blocks API tokens; resets unlock the account and revoke all sessions | `MemberManagementTest`, `StaffManagementTest`, `PlatformAuthTest` |
| Admin password resets | Workspace admins can reset only members who belong to this workspace alone (accounts are shared across workspaces), never the owner or themselves; owners are reset by the platform; staff never reset themselves | `MemberManagementTest`, `StaffManagementTest` |
| Session fixation | Session ID regenerated on login; invalidated on logout | — |
| Session management | DB sessions record `user_id` / `platform_admin_id`; device list, revoke one, revoke others (password), revoke on password change, admin "sign out everywhere" | `SessionManagementTest` |
| Suspicious activity | New-device sign-ins recorded in the login history (`login_events`) | `TenantLoginTest` |
| Open redirect | Post-login `url.intended` honoured only within the same area and tenant | `TenantLoginTest` |
| Security headers | Nonce CSP (`frame-ancestors 'none'`, `object-src 'none'`, `form-action 'self'`), XFO DENY, nosniff, Referrer-Policy, Permissions-Policy, COOP, HSTS on HTTPS | `SecurityHeadersTest` |
| Encrypted queue payloads | Notifications carrying tokens implement `ShouldBeEncrypted` | — |

### Authorisation (Phase 2)

| Control | Implementation | Test |
|---|---|---|
| Backend enforcement | Every admin route uses `can:<permission>`; navigation uses the same Gate checks | `AuthorizationTest` |
| Tenant permission resolution | `TenantAccess`: active membership only, roles owned by the tenant only, guard=tenant permissions only, widest data scope | `AuthorizationTest` |
| Corrupt or foreign pivots | A membership linked to another tenant's role grants nothing | `AuthorizationTest` |
| Platform ↔ tenant | Platform admins hold no tenant permissions; tenant owners hold no platform permissions | `AuthorizationTest` |
| Role editing | Only tenant-guard permission ids accepted (re-validated in the service); valid scopes only; Owner immutable; system roles undeletable; roles with members undeletable | `RoleManagementTest` |
| Member editing | Only this tenant's roles; the Owner role is never assignable; the owner can't be suspended or lose the Owner role; no self-suspension | `MemberManagementTest` |
| Cross-tenant ids | Roles and memberships from other tenants → 404 (scoped route-model binding) | `RoleManagementTest`, `MemberManagementTest` |
| Audit | Role, member, password and session actions are written to the append-only audit log | `RoleManagementTest`, `MemberManagementTest` |

### Platform administration (Phase 3)

| Control | Implementation | Test |
|---|---|---|
| Platform permission matrix | Every panel route uses `can:<platform permission>`; 3 roles × 12 pages verified | `PlatformAccessTest` |
| Explicit cross-tenant context | `platform.context` bypasses tenant scope only after `auth:platform` + forced password change; child resources use `scopeBindings()` | `DomainManagementTest`, `TenantLifecycleTest` |
| No impersonation | Support access is requested (reason, 15–240 min), **approved by the client**, read-only, auto-expiring, revocable by either side, every view audited in the client's log | `SupportAccessTest` |
| Destructive actions | Archive needs slug confirmation; permanent deletion needs archive age ≥ retention, slug + password re-auth; audit retained | `TenantLifecycleTest` |
| Data export | Auto-discovered tenant tables only, secrets/tokens stripped, streamed, audited | `TenantLifecycleTest` |
| Domain routing | No DNS ownership check (removed by design); central/reserved/duplicate names rejected; no routing before explicit activation by platform staff | `DomainManagementTest` |
| Branding uploads | Raster only (no SVG), content-sniffed via finfo, size/dimension caps, random names on the private disk, served only from the recorded path with `nosniff` + `default-src 'none'` | `BrandingManagementTest` |
| Delegated branding | Company Admins can change only fields the platform delegated; others are rejected; "powered by" is platform-only | `BrandingManagementTest` |
| Template integrity | Industry config schema-validated (modules, roles, shift/midnight consistency) | `IndustryTemplateTest` |
| Staff safeguards | Temporary password changed on first sign-in, no self role/status/password changes, last active Super Admin protected, deactivation revokes sessions | `StaffManagementTest` |
| Ownership transfer | Active members of the same tenant only; inside a workspace only the actual owner, with password re-auth | `TenantLifecycleTest`, `TenantAdministrationTest` |
| Client audit visibility | Tenant audit log is tenant-scoped; platform staff shown as "Platform support" | `TenantAdministrationTest` |

## Known limitations

- CSP allows `'unsafe-eval'` for Alpine.js expression evaluation (Livewire 3.8 bundles the standard Alpine build). Inline
  scripts still need the nonce. Violations are reported to `/csp-report`; set `HRMS_CSP_REPORT_STRICT=true` to also send a
  report-only policy without `'unsafe-eval'` and measure what a strict policy would block. Removing it needs a move to
  the Alpine CSP build with all inline `x-data` expressions rewritten as registered components.
- Backups are encrypted only when `HRMS_BACKUP_KEY` is set (`php artisan hrms:backup-key`); `hrms:doctor` warns otherwise.
- Not verified against MySQL or in a real browser yet (see PROGRESS.md).
- Revoking a session row signs out every identity in that browser session.
- "Remember me" isn't offered.
- The application sends no email and has no MFA. Email addresses are not verified, and temporary passwords must be
  shared out of band by the administrator who set them.
- Custom domains are not ownership-verified; platform staff must confirm a domain belongs to the client before adding it.

### Later phases (4–13)

| Control | Implementation |
|---|---|
| Payment webhooks | Signature verification per gateway, idempotency table, amounts re-checked server-side |
| Sensitive employee data | Encrypted casts for identity and bank fields; masked by default; `employees.sensitive` to reveal; never in API responses or audit diffs |
| Uploads | Content-type detection with `finfo` (client MIME/extension ignored), Office files accepted only when the ZIP contains the expected part, size limits, storage quota, private disk, authorised download controllers with `nosniff` and restrictive CSP |
| CSV exports | Formula-injection safe (`EmployeeImporter::csvSafe`) |
| Confidential records | Grievances visible only to the reporter and `grievances.manage`; every handler view audit-logged. Disciplinary records hidden from the employee until shared. Anonymous surveys store no employee id (HMAC prevents duplicates); results hidden below 3 responses |
| Approvals | Self-approval blocked everywhere (leave, expenses, timesheets, travel, requisitions, resignations, workflows); scope checks on every decision |
| Public endpoints | Career page: honeypot, consent, throttling, content-sniffed résumés. Offer responses: single-use 48-char tokens stored as SHA-256 |
| REST API | Sanctum tokens bound to one workspace (`tenant_id`), active membership and `api.access` re-checked on every call, read/write abilities, expiry, 120 req/min per token, JSON-only responses |
| Notifications | Opening a notification only follows links inside the same workspace |
| PWA | Service worker never caches pages or API responses |
| Backups | Stored outside the web root with an `.htaccess` deny; downloads audited and sent private/no-store; restore is CLI-only with `--force` |
| Installer | Active only until the lock file exists; every installer route then returns 404; strong Super Admin password required |

### Phase 14 additions

| Control | Implementation |
|---|---|
| Authorisation matrix | `tests/Feature/Security/AuthorizationMatrixTest`: every tenant route refuses guests; every `can:`-guarded tenant and platform route (all HTTP methods, all modules enabled) refuses a member/staff without the permission; the owner opens every parameterless page without a server error |
| Backup encryption | libsodium secretstream (XChaCha20-Poly1305, 64 KB authenticated chunks), key `HRMS_BACKUP_KEY` separate from `APP_KEY`; tampering and wrong keys fail closed; `hrms:backup-decrypt` for manual recovery |
| Dependency audit | `php .tools/dependency-audit.php composer.lock` (Packagist advisories) and `npm audit`. Run 2026-12-12: 122 Composer packages, 0 affected; npm 0 vulnerabilities |
| CSP reporting | `report-uri /csp-report` (CSRF-exempt, 30/min, logs directive + blocked origin without query strings); `upgrade-insecure-requests` on HTTPS |
| API sign-in | `POST /auth/token` uses the web login rules (throttle, lockout, membership, `api.access`); refused while the password is temporary; 10 req/min; oldest token rotated beyond 10 |
| Webhooks | HTTPS only, private/loopback/reserved addresses refused at save and send time (DNS re-checked), no redirects, HMAC-SHA256 signature with timestamp, payload carries identifiers only, paused after 20 consecutive failures |
| Messaging | Provider credentials encrypted per workspace; blank secret fields keep the stored value; members opt in per channel; daily SMS/WhatsApp cap; delivery log masks phone numbers |
| Attendance policy | QR codes are HMAC-SHA256 of a 30-second window with a per-site encrypted secret; geofence rejects GPS accuracy worse than 200 m; IP ranges checked server-side |
| Pre-joining portal | 48-char token stored as SHA-256, expires 30 days after joining date, closed on hire; details stored encrypted; uploads content-sniffed; HR document views audited |
| Candidate data | Manual erasure and scheduled retention purge (closed candidates only) delete résumés, portal data and uploads |
| 360° feedback / PIPs | Givers see only their own requests; subjects see feedback only after completion and anonymously when configured; PIPs hidden from the employee until shared |
| Delegation | Delegates act alongside the approver; each action records `on_behalf_of_user_id`; self-delegation refused |

## Operational rules

- Production: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_DRIVER=database`,
  `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` (recommended).
- Never commit `.env`. Rotate `APP_KEY` only with a planned re-encryption (encrypted fields use it).
- Keep `.env`, `storage/`, `vendor/` outside the web root (DEPLOYMENT.md).
- Treat every `TenantContext::bypass()` / `withoutTenancy()` as security-sensitive in code review.

## Privacy

The platform provides controls that help with privacy obligations (consent capture on the career page,
encrypted sensitive fields, scoped access, audit logs, data export per workspace, anonymous surveys, confidential
grievances). **It doesn't claim automatic legal compliance** with GDPR, India DPDP or any other law.

## Reporting vulnerabilities

Report suspected vulnerabilities privately to the platform owner. Don't open public issues.
