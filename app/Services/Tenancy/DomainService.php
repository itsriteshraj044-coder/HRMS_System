<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tenant domain lifecycle: added (ready) → active → disabled.
 *
 * There is no DNS ownership check. The application never configures DNS
 * records, addon domains or SSL certificates: the operator does that in the
 * hosting panel and then activates the domain here, which controls routing.
 */
class DomainService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
        private readonly TenantResolver $resolver,
    ) {}

    /** Turns "acme" into "acme.<subdomain_base>" for subdomain type. */
    public function normalizeInput(string $input, string $type): string
    {
        $host = TenantDomain::normalize($input);
        $base = config('hrms.subdomain_base');

        if ($type === TenantDomain::TYPE_SUBDOMAIN && $base && ! str_ends_with($host, '.'.strtolower($base))) {
            $host .= '.'.strtolower($base);
        }

        return $host;
    }

    public function add(Tenant $tenant, string $input, string $type): TenantDomain
    {
        if (! in_array($type, [TenantDomain::TYPE_SUBDOMAIN, TenantDomain::TYPE_CUSTOM], true)) {
            throw ValidationException::withMessages(['type' => __('domains.errors.type')]);
        }
        if ($type === TenantDomain::TYPE_SUBDOMAIN && ! config('hrms.subdomain_base')) {
            throw ValidationException::withMessages(['type' => __('domains.errors.no_subdomain_base')]);
        }

        if ($type === TenantDomain::TYPE_CUSTOM && ! app(\App\Services\Billing\Entitlements::class)->hasFeature($tenant, 'custom_domain')) {
            throw ValidationException::withMessages(['domain' => __('billing.feature_missing', ['feature' => __('billing.features.custom_domain')])]);
        }

        $host = $this->normalizeInput($input, $type);
        $this->assertValidHost($host, $type);

        return $this->context->bypass(function () use ($tenant, $host, $type) {
            if (TenantDomain::withoutTenancy()->where('domain', $host)->exists()) {
                throw ValidationException::withMessages(['domain' => __('domains.errors.taken')]);
            }

            $domain = new TenantDomain([
                'domain' => $host,
                'type' => $type,
                'status' => TenantDomain::STATUS_VERIFIED,
                'verified_at' => now(),
                'is_primary' => false,
            ]);
            $domain->tenant_id = $tenant->getKey();
            $domain->save();

            $this->audit->log('domain.added', $domain, tenant: $tenant, new: ['domain' => $host, 'type' => $type]);

            return $domain;
        });
    }

    /** Route traffic for a domain. The operator confirms hosting/SSL is configured. */
    public function activate(TenantDomain $domain, bool $sslConfirmed): void
    {
        $domain->forceFill([
            'verified_at' => $domain->verified_at ?? now(),
            'status' => TenantDomain::STATUS_ACTIVE,
            'ssl_status' => $sslConfirmed ? 'active' : 'pending',
        ])->save();
        $this->resolver->flush();
        $this->audit->log('domain.activated', $domain, tenant: $this->tenantOf($domain), new: ['domain' => $domain->domain, 'ssl_confirmed' => $sslConfirmed]);
    }

    public function disable(TenantDomain $domain): void
    {
        DB::transaction(function () use ($domain) {
            $domain->forceFill([
                'status' => TenantDomain::STATUS_DISABLED,
                'is_primary' => false,
            ])->save();
        });
        $this->resolver->flush();
        $this->audit->log('domain.disabled', $domain, tenant: $this->tenantOf($domain), new: ['domain' => $domain->domain]);
    }

    public function makePrimary(TenantDomain $domain): void
    {
        if ($domain->status !== TenantDomain::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['domain' => __('domains.errors.primary_inactive')]);
        }

        $this->context->bypass(function () use ($domain) {
            DB::transaction(function () use ($domain) {
                TenantDomain::withoutTenancy()->where('tenant_id', $domain->tenant_id)->update(['is_primary' => false]);
                $domain->forceFill(['is_primary' => true])->save();
            });
        });
        $this->audit->log('domain.primary_set', $domain, tenant: $this->tenantOf($domain), new: ['domain' => $domain->domain]);
    }

    public function remove(TenantDomain $domain): void
    {
        $this->audit->log('domain.removed', $domain, tenant: $this->tenantOf($domain), old: ['domain' => $domain->domain]);
        $domain->delete();
        $this->resolver->flush();
    }

    public function assertValidHost(string $host, string $type): void
    {
        $label = '(?!-)[a-z0-9-]{1,63}(?<!-)';
        if (strlen($host) > 253 || ! preg_match('/^'.$label.'(\.'.$label.')+$/', $host) || preg_match('/^\d+(\.\d+)+$/', $host)) {
            throw ValidationException::withMessages(['domain' => __('domains.errors.invalid')]);
        }

        foreach (config('hrms.central_domains') as $central) {
            if ($host === $central) {
                throw ValidationException::withMessages(['domain' => __('domains.errors.central')]);
            }
            // Custom domains may not hijack names under the platform's own hosts.
            if ($type === TenantDomain::TYPE_CUSTOM && str_ends_with($host, '.'.$central)) {
                throw ValidationException::withMessages(['domain' => __('domains.errors.central')]);
            }
        }

        $base = config('hrms.subdomain_base');
        if ($type === TenantDomain::TYPE_CUSTOM && $base && ($host === strtolower($base) || str_ends_with($host, '.'.strtolower($base)))) {
            throw ValidationException::withMessages(['domain' => __('domains.errors.use_subdomain_type')]);
        }
        if ($type === TenantDomain::TYPE_SUBDOMAIN) {
            $sub = substr($host, 0, -strlen('.'.strtolower((string) $base)));
            if (str_contains($sub, '.') || in_array($sub, config('hrms.reserved_slugs'), true)) {
                throw ValidationException::withMessages(['domain' => __('domains.errors.invalid_subdomain')]);
            }
        }
    }

    private function tenantOf(TenantDomain $domain): ?Tenant
    {
        return Tenant::query()->find($domain->tenant_id);
    }
}
