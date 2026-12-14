<?php

namespace App\Providers;

use App\Models\Industry;
use App\Models\Module;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\SupportAccessGrant;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantDomain;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Access\PermissionRegistry;
use App\Services\Access\TenantAccess;
use App\Services\Modules\ModuleManager;
use App\Services\Tenancy\Dns\DnsResolver;
use App\Services\Tenancy\Dns\NativeDnsResolver;
use App\Services\Tenancy\TenantResolver;
use App\Support\Session\HrmsDatabaseSessionHandler;
use App\Support\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! $this->app->runningInConsole() && ! \App\Support\Install\Installer::isInstalled()) {
            \App\Support\Install\Installer::bootstrapForInstall();
        }
        // MySQL/MariaDB-safe (<= 64 character) automatic index and foreign key names.
        $this->app->bind(\Illuminate\Database\Schema\Blueprint::class, \App\Support\Database\Blueprint::class);
        // Scoped: reset between requests and between queued jobs.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(TenantResolver::class);
        $this->app->scoped(ModuleManager::class);
        $this->app->scoped(TenantAccess::class);
        $this->app->scoped(\App\Services\Access\RecordScope::class);
        $this->app->scoped(\App\Services\Time\WorkCalendar::class);
        $this->app->bind(\Illuminate\Notifications\Channels\DatabaseChannel::class, \App\Notifications\Channels\TenantDatabaseChannel::class);
        $this->app->scoped(PermissionRegistry::class);
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
    }

    public function boot(): void
    {
        // Catch N+1 queries, silently discarded attributes and missing
        // attributes during development and tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Stable morph aliases so audit logs don't store class names.
        Relation::enforceMorphMap([
            'tenant' => Tenant::class,
            'user' => User::class,
            'platform_admin' => PlatformAdmin::class,
            'membership' => TenantMembership::class,
            'role' => Role::class,
            'industry' => Industry::class,
            'module' => Module::class,
            'tenant_domain' => TenantDomain::class,
            'tenant_branding' => TenantBranding::class,
            'support_access_grant' => SupportAccessGrant::class,
            'plan' => \App\Models\Plan::class,
            'subscription' => \App\Models\Subscription::class,
            'invoice' => \App\Models\Invoice::class,
            'payment' => \App\Models\Payment::class,
            'coupon' => \App\Models\Coupon::class,
            'tax_rate' => \App\Models\TaxRate::class,
        ] + \App\Support\MorphMap::modules());

        $this->configureAuthorization();
        $this->configureSecurity();
        $this->configureModules();
    }

    /** Hooks HR modules register with shared services (limit counters, HR policy handlers). */
    private function configureModules(): void
    {
        \App\Services\Billing\Entitlements::registerCounter('max_employees', fn (Tenant $t) => app(\App\Support\Tenancy\TenantContext::class)
            ->runAs($t, fn () => \App\Models\Employee::query()->current()->count()));
        \App\Services\Billing\Entitlements::registerCounter('max_branches', fn (Tenant $t) => app(\App\Support\Tenancy\TenantContext::class)
            ->runAs($t, fn () => \App\Models\Branch::query()->count()));
        \App\Services\Hr\HrPolicyApplier::registerDefaults();
        \App\Support\Dashboard\CoreWidgets::register();
        \App\Services\Time\TimeModule::register();
        \App\Services\Workflow\WorkflowModule::register();
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, [\App\Support\Notifications\NotificationPreferences::class, 'handle']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSent::class, fn ($e) => \App\Jobs\DeliverMessagingNotification::fromEvent($e));
    }

    /**
     * Permission keys act as Gate abilities:
     *   Gate::allows('users.invite')  /  ->middleware('can:users.invite')
     *
     * Platform admins are checked against the platform catalogue only;
     * tenant users against their roles in the ACTIVE tenant only. Abilities
     * that are not catalogue permissions fall through to model policies.
     */
    private function configureAuthorization(): void
    {
        Gate::before(function ($user, string $ability) {
            $registry = app(PermissionRegistry::class);

            if ($user instanceof PlatformAdmin) {
                return $registry->isPermission('platform', $ability)
                    ? $user->hasPlatformPermission($ability)
                    : null;
            }

            if ($user instanceof User && $registry->isPermission('tenant', $ability)) {
                $tenant = app(TenantContext::class)->get();

                return $tenant !== null && app(TenantAccess::class)->allows($user, $ability, $tenant);
            }

            return null;
        });
    }

    private function configureSecurity(): void
    {
        // Database sessions record user_id AND platform_admin_id.
        Session::extend('database', function ($app) {
            return new HrmsDatabaseSessionHandler(
                $app['db']->connection($app['config']['session.connection']),
                $app['config']['session.table'],
                $app['config']['session.lifetime'],
                $app,
            );
        });

        Password::defaults(function () {
            $rule = Password::min(12)->mixedCase()->numbers()->symbols();

            // Optional HIBP k-anonymity check (sends only a 5-char hash prefix).
            return config('hrms.security.check_breached_passwords') ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(20)->by('auth|'.$request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by('api|'.($request->user()?->currentAccessToken()?->id ?? $request->ip())));
        RateLimiter::for('auth-email', fn (Request $request) => [
            Limit::perMinute(5)->by('auth-email|'.$request->ip().'|'.strtolower((string) $request->input('email'))),
            Limit::perMinute(20)->by('auth-email-ip|'.$request->ip()),
        ]);
    }
}
