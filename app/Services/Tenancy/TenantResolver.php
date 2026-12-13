<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Support\Tenancy\TenantContext;

/**
 * Resolves tenants from trusted routing context only: a verified, active
 * domain mapping or the slug in the URL path. Never from request input.
 */
class TenantResolver
{
    /** @var array<string,?Tenant> */
    private array $hostCache = [];

    public function __construct(private readonly TenantContext $context) {}

    public function isCentralHost(string $host): bool
    {
        return in_array(TenantDomain::normalize($host), config('hrms.central_domains'), true);
    }

    /** Tenant owning an active + verified domain mapping for this host. */
    public function byHost(string $host): ?Tenant
    {
        $host = TenantDomain::normalize($host);

        if (array_key_exists($host, $this->hostCache)) {
            return $this->hostCache[$host];
        }

        $domain = $this->context->bypass(fn () => TenantDomain::withoutTenancy()
            ->where('domain', $host)
            ->where('status', TenantDomain::STATUS_ACTIVE)
            ->whereNotNull('verified_at')
            ->first());

        return $this->hostCache[$host] = $domain ? Tenant::query()->find($domain->tenant_id) : null;
    }

    public function bySlug(string $slug): ?Tenant
    {
        if (! preg_match(SlugValidator::PATTERN, $slug)) {
            return null;
        }

        return Tenant::query()->where('slug', strtolower($slug))->first();
    }

    public function flush(): void
    {
        $this->hostCache = [];
    }
}
