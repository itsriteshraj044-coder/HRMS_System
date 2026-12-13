<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tenant role administration.
 *
 * Rules:
 * - Only guard=tenant permissions can be granted (ids are re-checked here,
 *   not just in the form request).
 * - Scope must be a valid DataScope; non-scoped permissions are stored as "all".
 * - The Owner role is immutable. System role keys are immutable and system
 *   roles cannot be deleted. Custom roles with members cannot be deleted.
 */
class RoleManager
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantAccess $access,
    ) {}

    /**
     * @param  array<int|string,string>  $grants  permission id => scope
     */
    public function create(Tenant $tenant, string $name, ?string $description, array $grants): Role
    {
        return DB::transaction(function () use ($tenant, $name, $description, $grants) {
            $role = new Role([
                'guard' => Permission::GUARD_TENANT,
                'key' => $this->uniqueKey($tenant, $name),
                'name' => $name,
                'description' => $description,
                'is_system' => false,
            ]);
            $role->tenant_id = $tenant->getKey();
            $role->save();

            $applied = $this->syncGrants($role, $grants);
            $this->audit->log('role.created', $role, tenant: $tenant, new: ['name' => $name, 'permissions' => $applied]);

            return $role;
        });
    }

    /** @param array<int|string,string> $grants */
    public function update(Role $role, string $name, ?string $description, array $grants): Role
    {
        $this->assertEditable($role);

        return DB::transaction(function () use ($role, $name, $description, $grants) {
            $before = $role->permissions()->get()->mapWithKeys(fn ($p) => [$p->key => $p->pivot->scope])->sort()->all();
            $old = ['name' => $role->name, 'description' => $role->description, 'permissions' => $before];

            $role->fill(['name' => $name, 'description' => $description])->save();
            $applied = $this->syncGrants($role, $grants);

            $this->audit->log('role.updated', $role, tenant: $this->tenantOf($role), old: $old, new: ['name' => $name, 'description' => $description, 'permissions' => $applied]);

            return $role;
        });
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => __('roles.errors.system_delete')]);
        }
        if ($role->memberships()->exists()) {
            throw ValidationException::withMessages(['role' => __('roles.errors.has_members')]);
        }

        $this->audit->log('role.deleted', $role, tenant: $this->tenantOf($role), old: ['name' => $role->name, 'key' => $role->key]);
        $role->delete();
        $this->access->flush();
    }

    private function tenantOf(Role $role): ?Tenant
    {
        return $role->tenant_id ? Tenant::query()->find($role->tenant_id) : null;
    }

    public function isEditable(Role $role): bool
    {
        return ! ($role->is_system && $role->key === 'owner');
    }

    private function assertEditable(Role $role): void
    {
        if (! $this->isEditable($role)) {
            throw ValidationException::withMessages(['role' => __('roles.errors.owner_immutable')]);
        }
    }

    /**
     * @param  array<int|string,string>  $grants
     * @return array<string,string> applied key => scope
     */
    private function syncGrants(Role $role, array $grants): array
    {
        $ids = array_map('intval', array_keys($grants));
        $permissions = Permission::query()->whereIn('id', $ids)->get()->keyBy('id');

        $sync = [];
        $applied = [];
        foreach ($grants as $id => $scope) {
            $permission = $permissions->get((int) $id);
            if ($permission === null || $permission->guard !== Permission::GUARD_TENANT) {
                throw ValidationException::withMessages(['permissions' => __('roles.errors.invalid_permission')]);
            }
            if ($permission->supports_scope) {
                if (! is_string($scope) || ! DataScope::isValid($scope)) {
                    throw ValidationException::withMessages(['permissions' => __('roles.errors.invalid_scope')]);
                }
            } else {
                $scope = DataScope::ALL;
            }
            $sync[$permission->id] = ['scope' => $scope];
            $applied[$permission->key] = $scope;
        }

        $role->permissions()->sync($sync);
        $this->access->flush();
        ksort($applied);

        return $applied;
    }

    private function uniqueKey(Tenant $tenant, string $name): string
    {
        $base = 'custom_'.(Str::slug($name, '_') ?: 'role');
        $base = Str::limit($base, 56, '');
        $key = $base;
        $i = 2;
        while (Role::withoutTenancy()->where('tenant_id', $tenant->getKey())->where('guard', Permission::GUARD_TENANT)->where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }
}
