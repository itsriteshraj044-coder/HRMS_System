<?php

namespace App\Http\Controllers;

use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Support\Install\EnvWriter;
use App\Support\Install\Installer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Web installer for shared hosting (no SSH needed):
 * 1. requirements → 2. database (test, save, migrate, seed catalogue)
 * → 3. application settings + first Super Admin → lock file.
 * Every route returns 404 once the lock file exists.
 */
class InstallController extends Controller
{
    private function guard(): void
    {
        abort_if(Installer::isInstalled(), 404);
    }

    public function welcome(): View
    {
        $this->guard();

        return view('install.welcome', ['checks' => Installer::requirements(), 'ok' => Installer::requirementsMet()]);
    }

    public function database(): View
    {
        $this->guard();
        abort_unless(Installer::requirementsMet(), 403, __('install.requirements_failed'));

        return view('install.database', ['migrated' => session('install.migrated', false)]);
    }

    public function saveDatabase(Request $request): RedirectResponse
    {
        $this->guard();
        abort_unless(Installer::requirementsMet(), 403);
        $drivers = app()->runningUnitTests() ? ['mysql', 'mariadb', 'sqlite'] : ['mysql', 'mariadb'];
        $v = $request->validate([
            'driver' => ['required', Rule::in($drivers)],
            'host' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:190'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:190'],
            'username' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:190'],
        ]);
        if ($error = Installer::testConnection($v)) {
            throw ValidationException::withMessages(['database' => __('install.db_failed', ['error' => $error])]);
        }
        EnvWriter::set(Installer::envPath(), [
            'DB_CONNECTION' => $v['driver'], 'DB_HOST' => $v['host'] ?? '', 'DB_PORT' => (string) ($v['port'] ?? 3306),
            'DB_DATABASE' => $v['database'], 'DB_USERNAME' => $v['username'] ?? '', 'DB_PASSWORD' => $v['password'] ?? '',
        ]);

        // Run migrations + catalogue seed against the new connection now.
        @set_time_limit(600);
        config(['database.connections.installer' => Installer::connectionConfig($v), 'database.default' => 'installer']);
        DB::purge('installer');
        Artisan::call('migrate', ['--force' => true, '--database' => 'installer']);
        Artisan::call('db:seed', ['--force' => true, '--database' => 'installer']);
        session(['install.db' => $v, 'install.migrated' => true]);

        return redirect()->route('install.application')->with('status', __('install.db_ready'));
    }

    public function application(): View|RedirectResponse
    {
        $this->guard();
        if (! session('install.migrated')) {
            return redirect()->route('install.database');
        }

        return view('install.application', ['url' => request()->getSchemeAndHttpHost()]);
    }

    public function finish(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->guard();
        abort_unless(session('install.migrated'), 419);
        $v = $request->validate([
            'app_name' => ['required', 'string', 'max:80'], 'app_url' => ['required', 'url:https,http', 'max:190'],
            'central_domain' => ['required', 'string', 'max:190', 'regex:/^[a-z0-9.-]+$/i'],
            'mail_from' => ['nullable', 'email', 'max:190'],
            'admin_name' => ['required', 'string', 'max:120'], 'admin_email' => ['required', 'email', 'max:190'],
            'admin_password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        // .env now holds the new database settings, so this request already uses it.
        DB::transaction(function () use ($v, $audit) {
            $context = app(TenantContext::class);
            $role = $context->bypass(fn () => Role::withoutTenancy()->where('guard', 'platform')->where('key', 'super_admin')->firstOrFail());
            abort_if(PlatformAdmin::query()->where('email', strtolower($v['admin_email']))->exists(), 422, __('install.admin_exists'));
            $admin = new PlatformAdmin(['name' => $v['admin_name'], 'email' => strtolower($v['admin_email']), 'password' => $v['admin_password']]);
            $admin->email_verified_at = now();
            $admin->password_changed_at = now();
            $admin->save();
            $admin->roles()->attach($role->getKey());
            $audit->log('platform_admin.created_via_installer', $admin, new: ['email' => $admin->email]);
        });

        EnvWriter::set(Installer::envPath(), array_filter([
            'APP_NAME' => $v['app_name'], 'HRMS_PRODUCT_NAME' => $v['app_name'], 'APP_URL' => rtrim($v['app_url'], '/'),
            'APP_ENV' => 'production', 'APP_DEBUG' => false, 'HRMS_CENTRAL_DOMAINS' => strtolower($v['central_domain']),
            'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'database',
            'MAIL_FROM_ADDRESS' => $v['mail_from'] ?? null,
        ], fn ($x) => $x !== null));
        Installer::writeLock(['admin' => strtolower($v['admin_email'])]);
        session()->forget(['install.db', 'install.migrated']);
        try {
            Artisan::call('optimize:clear');
        } catch (\Throwable) {
            // Caches may not exist yet on a fresh install.
        }

        return redirect()->route('install.done');
    }

    public function done(): View
    {
        // The lock now exists; show the next steps once.
        return view('install.done');
    }
}
