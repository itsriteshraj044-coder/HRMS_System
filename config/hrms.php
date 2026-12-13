<?php

$appHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';

return [
    'product_name' => env('HRMS_PRODUCT_NAME', 'HRMS Cloud'),

    // Interface languages. English is complete; other languages translate the
    // common interface and fall back to English for untranslated screens.
    'locales' => ['en' => 'English', 'hi' => 'हिन्दी (Hindi)'],

    // Installation: HRMS_INSTALLED=true skips the web installer (e.g. when installed over SSH).
    'installed' => env('HRMS_INSTALLED'),
    // Git/file deployments (hPanel Git): release.json is written by the build; the scheduler applies
    // a new release once (backup -> migrate -> catalogue -> clear caches). See docs/AUTO_DEPLOY.md.
    'deploy' => [
        'release_file' => base_path('release.json'),
        'state_file' => storage_path('app/deployed-release.json'),
        'backup' => (bool) env('HRMS_DEPLOY_BACKUP', true),
    ],

    'install' => [
        'lock' => storage_path('app/installed.json'),
        'env_path' => base_path('.env'),
    ],

    // Backups (hrms:backup, daily 01:30 by default).
    // Country code added to employee phone numbers without one (SMS / WhatsApp).
    'default_phone_country_code' => env('HRMS_DEFAULT_PHONE_CODE', '+91'),

    'csp' => [
        // Also send a report-only policy without 'unsafe-eval' to measure strict-CSP readiness.
        'report_strict' => (bool) env('HRMS_CSP_REPORT_STRICT', false),
        'log_channel' => env('HRMS_CSP_LOG_CHANNEL'),
    ],

    'backups' => [
        'path' => storage_path('app/backups'),
        'retention_days' => (int) env('HRMS_BACKUP_RETENTION_DAYS', 14),
        'include_files' => (bool) env('HRMS_BACKUP_FILES', true),
        'schedule' => env('HRMS_BACKUP_TIME', '01:30'),
        // base64 32-byte key (php artisan hrms:backup-key). When set, archives are encrypted (.enc).
        'encryption_key' => env('HRMS_BACKUP_KEY'),
    ],

    // Application release (shown in system health; bump per release).
    'version' => '0.14.0',

    // Archived workspaces can be permanently deleted only after this many days.
    'deletion_retention_days' => (int) env('HRMS_DELETION_RETENTION_DAYS', 30),

    /*
    | Hosts that serve the platform itself (marketing page, platform admin
    | panel, path-based tenant URLs). Any other host must be an active,
    | verified tenant domain or the request is rejected.
    */
    'central_domains' => array_values(array_filter(array_unique(array_merge(
        [strtolower($appHost)],
        array_map('trim', explode(',', strtolower((string) env('HRMS_CENTRAL_DOMAINS', ''))))
    )))),

    /*
    | Base domain for tenant subdomains (e.g. "example.com" gives
    | acme.example.com). Requires wildcard DNS + wildcard SSL on the host.
    */
    'subdomain_base' => env('HRMS_SUBDOMAIN_BASE'),

    // URL segment for path-based tenancy: /{prefix}/{slug}/...
    'tenant_path_prefix' => 't',

    // Paths on tenant domains that are never rewritten into the tenant path.
    'domain_passthrough_paths' => ['build', 'livewire', 'up', 'favicon.ico', 'robots.txt', 'storage', 'api', 'branding', 'sw.js', 'offline.html', 'install', 'icons'],

    'reserved_slugs' => [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'build', 'dashboard', 'docs', 'help',
        'install', 'livewire', 'login', 'logout', 'platform', 'register', 'static', 'status',
        'storage', 'support', 'system', 'www', 'mail', 'up', 't',
    ],

    'invitation_ttl_hours' => (int) env('HRMS_INVITATION_TTL_HOURS', 72),

    // Private disk for tenant files. Never a public disk.
    'tenant_disk' => env('HRMS_TENANT_DISK', 'local'),

    'security' => [
        // Failed password / MFA attempts before an account is locked.
        'max_login_attempts' => (int) env('HRMS_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('HRMS_LOCKOUT_MINUTES', 15),
        // Platform (Super Admin) staff must enrol in MFA before using the panel.
        'platform_mfa_required' => (bool) env('HRMS_PLATFORM_MFA_REQUIRED', true),
        // Check new passwords against Have I Been Pwned (k-anonymity; outbound HTTPS).
        'check_breached_passwords' => (bool) env('HRMS_CHECK_BREACHED_PASSWORDS', false),
    ],
];
