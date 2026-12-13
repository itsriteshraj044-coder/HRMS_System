<?php

namespace App\Jobs\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\Exceptions\TenantContextMissing;
use App\Support\Tenancy\TenantContext;
use Closure;

class RestoreTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        $tenantId = $job->tenantId ?? null;
        if ($tenantId === null) {
            throw new TenantContextMissing('Tenant-aware job ['.$job::class.'] was dispatched without a tenant.');
        }

        $tenant = Tenant::query()->find($tenantId);
        if ($tenant === null || ! $tenant->isAccessible()) {
            // Tenant deleted, archived or suspended since dispatch: drop silently.
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        return app(TenantContext::class)->runAs($tenant, fn () => $next($job));
    }
}
