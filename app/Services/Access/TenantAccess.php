<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a user's effective tenant permissions (and the widest data scope
 * per permission) from all roles on their ACTIVE membership in a tenant.
 *
 * Only roles owned by that tenant and only guard=tenant permissions count,
 * so a role id from another tenant or a platform permission can never grant
 * anything here — even if a bad pivot row existed.
 */
class TenantAccess
{
    /** @var array<string,array<string,string>> "tenantId:userId" => [permission => scope] */
    private array $cache = [];

    public function __construct(private readonly TenantContext $context) {}

    /** @return array<string,string> permission key => widest scope */
    public function permissions(User $user, ?Tenant $tenant = null): array
    {
        $tenant ??= $this->context->get();
        if ($tenant === null || ! $user->is_active) {
            return [];
        }

        $key = $tenant->getKey().':'.$user->getKey();

        return $this->cache[$key] ??= $this->load($user, $tenant);
    }

    public function allows(User $user, string $permission, ?Tenant $tenant = null): bool
    {
        return isset($this->permissions($user, $tenant)[$permission]);
    }

    /** Widest data scope the user holds for a permission, or null if not granted. */
    public function scope(User $user, string $permission, ?Tenant $tenant = null): ?string
    {
        return $this->permissions($user, $tenant)[$permission] ?? null;
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array<string,string> */
    private function load(User $user, Tenant $tenant): array
    {
        $rows = DB::table('tenant_memberships as m')
            ->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('m.tenant_id', $tenant->getKey())
            ->where('m.user_id', $user->getKey())
            ->where('m.status', TenantMembership::STATUS_ACTIVE)
            ->where('r.tenant_id', $tenant->getKey())
            ->where('r.guard', Permission::GUARD_TENANT)
            ->where('p.guard', Permission::GUARD_TENANT)
            ->get(['p.key', 'rp.scope', 'p.supports_scope']);

        $out = [];
        foreach ($rows as $row) {
            $scope = $row->supports_scope ? $row->scope : DataScope::ALL;
            $current = $out[$row->key] ?? null;
            if ($current === null || DataScope::rank($scope) > DataScope::rank($current)) {
                $out[$row->key] = $scope;
            }
        }
        ksort($out);

        return $out;
    }
}
