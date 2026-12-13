<?php

use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Services\Catalogue\CatalogueSynchronizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('hrms:catalogue {--overwrite-industries : Reset system industry templates to code defaults}', function (CatalogueSynchronizer $catalogue) {
    $counts = $catalogue->sync((bool) $this->option('overwrite-industries'));
    foreach ($counts as $k => $v) {
        $this->line(str_pad($k, 18).$v);
    }
    $this->info('Catalogue synchronised.');
})->purpose('Sync modules, permissions, industry templates and system roles (idempotent; run on every deploy)');

Artisan::command('hrms:platform-admin {--email=} {--name=} {--role=super_admin}', function (TenantContext $context, AuditLogger $audit) {
    $name = $this->option('name') ?: text('Full name', required: true);
    $email = strtolower($this->option('email') ?: text('Email', required: true));
    $secret = password('Password (min 12 chars, mixed case, number, symbol)', required: true);
    $confirm = password('Confirm password', required: true);

    $validator = Validator::make(
        ['name' => $name, 'email' => $email, 'password' => $secret, 'password_confirmation' => $confirm],
        [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:platform_admins,email'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ],
    );
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    $role = $context->bypass(fn () => Role::withoutTenancy()->where('guard', 'platform')->where('key', $this->option('role'))->first());
    if (! $role) {
        $this->error('Platform role not found. Run `php artisan hrms:catalogue` first.');

        return 1;
    }

    $admin = new PlatformAdmin(['name' => $name, 'email' => $email, 'password' => $secret]);
    $admin->email_verified_at = now();
    $admin->password_changed_at = now();
    $admin->save();
    $admin->roles()->attach($role->getKey());

    $audit->log('platform_admin.created_via_cli', $admin, new: ['email' => $email, 'role' => $role->key]);
    $this->info("Platform admin {$email} created with role {$role->name}. Enable MFA after first sign-in.");

    return 0;
})->purpose('Create a platform (Super Admin panel) account interactively');

Artisan::command('hrms:billing-run', function (\App\Services\Billing\SubscriptionService $subscriptions) {
    foreach ($subscriptions->runLifecycle() as $k => $v) {
        $this->line(str_pad($k, 12).$v);
    }
    $this->info('Billing lifecycle run complete.');
})->purpose('Convert trials, renew subscriptions, flag overdue invoices, expire, send reminders (daily; idempotent)');

Artisan::command('hrms:attendance-close {--date= : Work date to close (default: yesterday in each workspace time zone)}', function (\App\Services\Time\AttendanceService $attendance, TenantContext $context) {
    $total = 0;
    $tenants = $context->bypass(fn () => \App\Models\Tenant::query()->whereIn('status', ['trial', 'active'])->get());
    foreach ($tenants as $tenant) {
        if (! app(\App\Services\Modules\ModuleManager::class)->isUsable('attendance', $tenant)) {
            continue;
        }
        $rules = $context->runAs($tenant, fn () => $attendance->rules());
        if (! ($rules['auto_mark_absent'] ?? true)) {
            continue;
        }
        $date = $this->option('date') ? \Illuminate\Support\Carbon::parse($this->option('date')) : now($tenant->timezone)->subDay()->startOfDay();
        $total += $attendance->closeDay($tenant, $date);
    }
    $this->info("Closed attendance: {$total} record(s) created.");
})->purpose('Mark absences, leave, holidays and weekly offs for the previous day (idempotent)');

Artisan::command('hrms:operations-tick', function (TenantContext $context) {
    $tickets = 0;
    $reminders = 0;
    $escalated = 0;
    $tenants = $context->bypass(fn () => \App\Models\Tenant::query()->whereIn('status', ['trial', 'active'])->get());
    $modules = app(\App\Services\Modules\ModuleManager::class);
    foreach ($tenants as $tenant) {
        if ($modules->isUsable('helpdesk', $tenant)) {
            $tickets += $context->runAs($tenant, fn () => app(\App\Services\Operations\HelpdeskService::class)->flagBreaches());
        }
        if ($modules->isUsable('compliance', $tenant)) {
            $reminders += $context->runAs($tenant, fn () => app(\App\Services\Operations\ComplianceService::class)->sendReminders());
        }
        if ($modules->isUsable('workflows', $tenant)) {
            $escalated += $context->runAs($tenant, fn () => app(\App\Services\Workflow\WorkflowService::class)->escalateDue());
        }
    }
    $this->info("SLA breaches flagged: {$tickets}; compliance reminders sent: {$reminders}; approvals escalated: {$escalated}.");
})->purpose('Flag helpdesk SLA breaches, send compliance reminders and escalate overdue approvals (hourly; idempotent)');

Artisan::command('hrms:backup {--no-files : Database only} {--prune : Also delete archives older than the retention period}', function (\App\Services\System\BackupService $backups) {
    $db = $backups->backupDatabase();
    $this->info("Database backup: {$db}");
    if (! $this->option('no-files') && config('hrms.backups.include_files')) {
        $files = $backups->backupFiles();
        $this->info($files ? "Files backup: {$files}" : 'Files backup skipped (ZipArchive unavailable).');
    }
    if ($this->option('prune')) {
        $this->info('Pruned: '.$backups->prune());
    }
})->purpose('Back up the database (pure PHP dump) and private files to storage/app/backups');

Artisan::command('hrms:post-deploy {--force : Re-apply the current release even if it was already applied}', function (\App\Services\System\ReleaseUpdater $updater) {
    $result = $updater->run((bool) $this->option('force'));
    $line = $result['status'].(isset($result['release']) ? ' '.$result['release'] : '').(isset($result['message']) ? ': '.$result['message'] : '');
    if ($result['status'] === 'failed') {
        $this->error($line);

        return 1;
    }
    $this->info($line);

    return 0;
})->purpose('Apply a newly deployed release once: backup, new migrations, catalogue sync, cache clear (runs every minute)');

Artisan::command('hrms:backup-key {--show : Only print, do not write .env}', function () {
    $key = \App\Services\System\BackupCrypto::generateKey();
    $this->line($key);
    $this->warn('Store this key safely OFF the server. Without it, encrypted backups cannot be restored.');
    $this->line('Add it to .env as HRMS_BACKUP_KEY='.$key);
})->purpose('Generate a backup encryption key');

Artisan::command('hrms:backup-decrypt {name : Encrypted backup file name (.enc)} {--out= : Output path (default: next to it, without .enc)}', function (\App\Services\System\BackupService $backups) {
    $source = $backups->path($this->argument('name'));
    $target = $this->option('out') ?: preg_replace('/\.enc$/', '', $source);
    \App\Services\System\BackupCrypto::decryptFile($source, $target);
    $this->info('Decrypted to '.$target);
})->purpose('Decrypt an encrypted backup archive for manual inspection or restore elsewhere');

Artisan::command('hrms:backup-restore {name : Backup file name, e.g. hrms-db-20270101-013000.sql.gz} {--force : Required; overwrites the current database}', function (\App\Services\System\BackupService $backups) {
    if (! $this->option('force')) {
        $this->error('Restoring replaces ALL current data. Re-run with --force after taking a fresh backup.');

        return 1;
    }
    $count = $backups->restoreDatabase($this->argument('name'));
    $this->info("Restored {$count} statement(s). Run `php artisan migrate --force` if the backup came from an older version.");

    return 0;
})->purpose('Restore a database backup (destructive; CLI only)');

Artisan::command('hrms:doctor', function (\App\Services\System\SystemHealth $health) {
    $rows = array_map(fn ($c) => [strtoupper($c['status']), $c['key'], $c['detail']], $health->checks());
    $this->table(['Status', 'Check', 'Detail'], $rows);

    return $health->healthy() ? 0 : 1;
})->purpose('Check the deployment: requirements, database, migrations, cron, queue, storage, backups');

Artisan::command('hrms:package {--output= : Directory for the zip (default build/releases)} {--allow-dev : Package even if dev dependencies are installed}', function () {
    $out = $this->option('output') ?: base_path('build/releases');
    if (! class_exists(\ZipArchive::class)) {
        $this->error('ZipArchive (ext-zip) is required.');

        return 1;
    }
    if (! is_file(public_path('build/manifest.json'))) {
        $this->error('Frontend assets are missing. Run `npm ci && npm run build` first.');

        return 1;
    }
    if (is_dir(base_path('vendor/phpunit')) && ! $this->option('allow-dev')) {
        $this->error('Dev dependencies are installed. Run `composer install --no-dev --optimize-autoloader` first (or pass --allow-dev).');

        return 1;
    }
    @mkdir($out, 0755, true);
    $file = rtrim($out, '/\\').DIRECTORY_SEPARATOR.'hrms-'.config('hrms.version').'-'.now()->format('Ymd-His').'.zip';
    $exclude = ['.git', '.github', '.idea', '.vscode', '.tools', 'node_modules', 'tests', 'build', 'storage', '.env', 'database/database.sqlite', '.phpunit.result.cache', '.phpunit.cache'];
    $zip = new \ZipArchive;
    $zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    $base = realpath(base_path());
    $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
        new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
        function ($f) use ($base, $exclude) {
            $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/');

            return ! in_array($rel, $exclude, true) && ! in_array(explode('/', $rel)[0], ['node_modules', '.git'], true);
        }
    ));
    $n = 0;
    foreach ($it as $f) {
        if ($f->isFile()) {
            $zip->addFile($f->getPathname(), ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($base))), '/'));
            $n++;
        }
    }
    // Empty storage skeleton (writable dirs the app expects).
    foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $d) {
        $zip->addFromString($d.'/.gitignore', "*\n!.gitignore\n");
    }
    $zip->close();
    $this->info("Release package: {$file} ({$n} files)");

    return 0;
})->purpose('Build a deployable zip (excludes .env, tests, node_modules, storage contents)');

Artisan::command('hrms:webhooks-retry', function (\App\Services\Integrations\WebhookService $webhooks) {
    $this->info('Webhook deliveries succeeded on retry: '.$webhooks->retryDue().'.');
})->purpose('Retry pending outbound webhook deliveries (every 5 minutes)');

Artisan::command('hrms:recruitment-retention', function (TenantContext $context) {
    $total = 0;
    $tenants = $context->bypass(fn () => \App\Models\Tenant::query()->whereIn('status', ['trial', 'active', 'expired'])->get());
    foreach ($tenants as $tenant) {
        if (app(\App\Services\Modules\ModuleManager::class)->isUsable('recruitment', $tenant)) {
            $total += $context->runAs($tenant, fn () => app(\App\Services\Talent\PrejoinService::class)->applyRetention());
        }
    }
    $this->info("Candidates erased under retention rules: {$total}.");
})->purpose('Erase personal data of closed candidates after the workspace retention period (daily)');

/*
| Shared-hosting background processing: cron runs `schedule:run` every
| minute; this drains the database queue in a bounded run instead of a
| permanent worker.
*/
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=30')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();
// Finishes Git (hPanel) deployments: no-op unless release.json changed.
Schedule::command('hrms:post-deploy')->everyMinute()->withoutOverlapping(30);
Schedule::command('auth:clear-resets')->everyFifteenMinutes();
Schedule::command('hrms:billing-run')->dailyAt('02:00')->withoutOverlapping(30);
Schedule::command('hrms:attendance-close')->hourlyAt(15)->withoutOverlapping(30);
Schedule::command('hrms:operations-tick')->hourlyAt(25)->withoutOverlapping(30);
Schedule::command('hrms:recruitment-retention')->dailyAt('03:10')->withoutOverlapping(60);
Schedule::command('hrms:webhooks-retry')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('hrms:backup --prune')->dailyAt(config('hrms.backups.schedule', '01:30'))->withoutOverlapping(120);
// Heartbeat so `hrms:doctor` can tell whether the cron job is running.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever(\App\Services\System\SystemHealth::HEARTBEAT_KEY, now()->toIso8601String()))->everyMinute()->name('hrms-heartbeat');
