<?php

use App\Http\Middleware\EnforceSubscriptionAccess;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsurePlatformPasswordChanged;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\MapTenantDomain;
use App\Http\Middleware\PlatformContext;
use App\Http\Middleware\RedirectIfAuthenticatedInArea;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/platform.php'));
            Route::middleware('web')->group(base_path('routes/tenant.php'));
            Route::middleware(['api', \App\Http\Middleware\ForceJson::class, SecurityHeaders::class])->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Host -> tenant mapping must happen before routing.
        $middleware->prepend(MapTenantDomain::class);
        $middleware->web(prepend: [\App\Http\Middleware\RedirectToInstaller::class], append: [SecurityHeaders::class]);
        // Gateway webhooks are authenticated by signature, not session/CSRF.
        $middleware->validateCsrfTokens(except: ['webhooks/billing/*', 'csp-report']);

        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'tenant.member' => EnsureTenantMember::class,
            'area.guest' => RedirectIfAuthenticatedInArea::class,
            'platform.password' => EnsurePlatformPasswordChanged::class,
            'platform.context' => PlatformContext::class,
            'module' => EnsureModuleEnabled::class,
            'subscription' => EnforceSubscriptionAccess::class,
            'api.token' => \App\Http\Middleware\EnsureApiToken::class,
        ]);

        // Tenant identification runs before authentication (so suspended or
        // archived workspaces are rejected first) and therefore also before
        // route-model binding (bound models resolve inside the tenant scope).
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: IdentifyTenant::class);
        // Platform requests bypass tenant scoping — after auth, before binding.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: PlatformContext::class);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            if ($request->routeIs('platform.*')) {
                return route('platform.login');
            }
            // IdentifyTenant runs first and activates the tenant context.
            $tenant = app(TenantContext::class)->get();
            if ($tenant) {
                return route('tenant.login', ['tenant' => $tenant->slug]);
            }

            return route('landing');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
