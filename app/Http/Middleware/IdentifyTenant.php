<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\Tenancy\TenantResolver;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware for every tenant route (/t/{tenant}/...).
 *
 * Resolves the tenant from the route slug, enforces agreement with a mapped
 * domain, applies status rules, and activates the TenantContext.
 */
class IdentifyTenant
{
    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $param = $request->route('tenant');
        $tenant = $param instanceof Tenant ? $param : $this->resolver->bySlug((string) $param);

        if ($tenant === null || $tenant->status->isHidden()) {
            abort(404);
        }

        // On a tenant domain, only that tenant's slug is reachable.
        $domainTenantId = $request->attributes->get('hrms.domain_tenant_id');
        if ($domainTenantId !== null && (int) $domainTenantId !== $tenant->getKey()) {
            abort(404);
        }

        if (! $tenant->isAccessible()) {
            return response()->view('tenant.unavailable', ['tenant' => $tenant], 403);
        }

        $this->context->set($tenant);
        URL::defaults(['tenant' => $tenant->slug]);

        // Controllers receive route parameters positionally; drop {tenant}
        // so it never shifts into a model argument. The tenant is available
        // via TenantContext, and route() still fills the slug via URL::defaults.
        $request->route()->forgetParameter('tenant');

        if ($tenant->locale) {
            app()->setLocale($tenant->locale);
        }

        return $next($request);
    }

    /** Clear context once the response is sent (long-lived workers / tests). */
    public function terminate(Request $request, Response $response): void
    {
        $this->context->forget();
    }
}
