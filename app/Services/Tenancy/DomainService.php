<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\Dns\DnsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tenant domain lifecycle: pending → verified (DNS TXT proof) → active.
 *
 * The application never configures DNS records, addon domains or SSL
 * certificates. The operator does that in the hosting panel; this service
 * records ownership proof and controls routing. Subdomains of the platform's
 * own base domain are pre-verified (we control that zone) but still need
 * wildcard DNS + SSL on the host before activation.
 */
class DomainService
{
    public const TXT_PREFIX = '_hrms-verify';

    public function __construct(
        private readonly DnsResolver $dns,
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
                'status' => $type === TenantDomain::TYPE_SUBDOMAIN ? TenantDomain::STATUS_VERIFIED : TenantDomain::STATUS_PENDING,
                'verified_at' => $type === TenantDomain::TYPE_SUBDOMAIN ? now() : null,
                'verification_token' => Str::random(40),
                'is_primary' => false,
            ]);
            $domain->tenant_id = $tenant->getKey();
            $domain->save();

            $this->audit->log('domain.added', $domain, tenant: $tenant, new: ['domain' => $host, 'type' => $type]);

            return $domain;
        });
    }

    public function txtHost(TenantDomain $domain): string
    {
        return self::TXT_PREFIX.'.'.$domain->domain;
    }

    public function txtValue(TenantDomain $domain): string
    {
        return 'hrms-verify='.$domain->verification_token;
    }

    /** Checks the TXT record now. Returns true when verified. */
    public function verify(TenantDomain $domain): bool
    {
        if ($domain->verified_at !== null) {
            return true;
        }

        $expected = $this->txtValue($domain);
        $found = collect($this->dns->txtRecords($this->txtHost($domain)))
            ->contains(fn ($v) => hash_equals($expected, trim($v, " \"\t")));

        $domain->forceFill([
            'last_checked_at' => now(),
            'status' => $found ? TenantDomain::STATUS_VERIFIED : TenantDomain::STATUS_FAILED,
            'verified_at' => $found ? now() : null,
        ])->save();

        $this->audit->log($found ? 'domain.verified' : 'domain.verification_failed', $domain, tenant: $this->tenantOf($domain), new: ['domain' => $domain->domain]);

        return $found;
    }

    /** Route traffic for a verified domain. The operator confirms hosting/SSL is configured. */
    public function activate(TenantDomain $domain, bool $sslConfirmed): void
    {
        if ($domain->verified_at === null) {
            throw ValidationException::withMessages(['domain' => __('domains.errors.not_verified')]);
        }

        $domain->forceFill([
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
