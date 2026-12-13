<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tenant roles (guard=tenant, tenant_id set) are tenant-scoped like any other
 * tenant-owned model. Platform roles (guard=platform, tenant_id NULL) are only
 * reachable from platform code via withoutTenancy()/bypass.
 */
class Role extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'permissions_synced_at' => 'datetime'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withPivot('scope');
    }

    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(TenantMembership::class, 'membership_roles', 'role_id', 'membership_id');
    }
}
