<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Support\Tenancy\TenantContext;

/** Typed access to tenant_settings rows (group + key => JSON value). */
class TenantSettings
{
    public function __construct(private readonly TenantContext $context) {}

    public function get(Tenant $tenant, string $group, string $key, mixed $default = null): mixed
    {
        $row = $this->context->bypass(fn () => TenantSetting::withoutTenancy()
            ->where('tenant_id', $tenant->getKey())
            ->where('group', $group)
            ->where('key', $key)
            ->first());

        return $row ? $row->value : $default;
    }

    public function put(Tenant $tenant, string $group, string $key, mixed $value): void
    {
        $this->context->bypass(function () use ($tenant, $group, $key, $value) {
            $row = TenantSetting::withoutTenancy()->firstOrNew([
                'tenant_id' => $tenant->getKey(), 'group' => $group, 'key' => $key,
            ]);
            $row->tenant_id = $tenant->getKey();
            $row->value = $value;
            $row->save();
        });
    }

    public function requiresMfa(Tenant $tenant): bool
    {
        return (bool) $this->get($tenant, 'security', 'require_mfa', false);
    }
}
