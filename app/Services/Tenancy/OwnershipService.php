<?php

namespace App\Services\Tenancy;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Services\Access\TenantAccess;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfers workspace ownership to another ACTIVE member. The new owner gets
 * the Owner role; the previous owner keeps access as Company Admin.
 * Used by the platform panel and by the current owner inside the workspace.
 */
class OwnershipService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantAccess $access,
        private readonly TenantContext $context,
    ) {}

    public function transfer(Tenant $tenant, TenantMembership $to): void
    {
        if ($to->tenant_id !== $tenant->getKey() || $to->status !== TenantMembership::STATUS_ACTIVE) {
            throw ValidationException::withMessages(['membership' => __('tenants.errors.owner_must_be_active')]);
        }
        if ($to->is_owner) {
            throw ValidationException::withMessages(['membership' => __('tenants.errors.already_owner')]);
        }

        $this->context->bypass(function () use ($tenant, $to) {
            DB::transaction(function () use ($tenant, $to) {
                $roles = Role::withoutTenancy()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('guard', Permission::GUARD_TENANT)
                    ->whereIn('key', ['owner', 'company_admin'])
                    ->pluck('id', 'key');

                $current = TenantMembership::withoutTenancy()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('is_owner', true)
                    ->lockForUpdate()
                    ->first();

                if ($current) {
                    $current->forceFill(['is_owner' => false])->save();
                    $current->roles()->detach($roles['owner']);
                    if (isset($roles['company_admin'])) {
                        $current->roles()->syncWithoutDetaching([$roles['company_admin']]);
                    }
                }

                $to->forceFill(['is_owner' => true])->save();
                $to->roles()->syncWithoutDetaching([$roles['owner']]);

                $this->audit->log('tenant.ownership_transferred', $tenant, tenant: $tenant,
                    old: ['owner_user_id' => $current?->user_id],
                    new: ['owner_user_id' => $to->user_id]);
            });
        });

        $this->access->flush();
    }
}
