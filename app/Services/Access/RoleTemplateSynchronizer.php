<?php

namespace App\Services\Access;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Materialises role templates (database/data/roles.php) into roles.
 *
 * - Creating a role grants everything its template resolves to.
 * - Re-syncing an existing system role only ADDS permissions created after
 *   the role's permissions_synced_at, so tenant customisations (revoked
 *   permissions, narrowed scopes) are preserved.
 * - The tenant "owner" role is always kept at full tenant permissions.
 */
class RoleTemplateSynchronizer
{
    public function __construct(
        private readonly PermissionMatcher $matcher,
        private readonly TenantContext $context,
    ) {}

    /** @return array<string,array{name:string,description:string,grants:list<array{0:string,1:?string}>}> */
    public function templates(string $guard): array
    {
        return (require database_path('data/roles.php'))[$guard] ?? [];
    }

    public function syncPlatformRoles(): void
    {
        $this->context->bypass(fn () => $this->syncGuard(Permission::GUARD_PLATFORM, null));
    }

    public function syncTenantRoles(Tenant $tenant): void
    {
        $this->context->bypass(fn () => $this->syncGuard(Permission::GUARD_TENANT, $tenant));
    }

    private function syncGuard(string $guard, ?Tenant $tenant): void
    {
        $templates = $this->templates($guard);
        $catalogue = Permission::query()->where('guard', $guard)->get(['id', 'key', 'supports_scope', 'created_at']);
        $keys = $catalogue->pluck('key')->all();
        $byKey = $catalogue->keyBy('key');

        DB::transaction(function () use ($templates, $guard, $tenant, $keys, $byKey) {
            foreach ($templates as $roleKey => $template) {
                $role = Role::withoutTenancy()
                    ->where('guard', $guard)
                    ->where('key', $roleKey)
                    ->where('tenant_id', $tenant?->getKey())
                    ->first();

                $isNew = $role === null;

                if ($isNew) {
                    $role = new Role([
                        'guard' => $guard,
                        'key' => $roleKey,
                        'name' => $template['name'],
                        'description' => $template['description'] ?? null,
                        'is_system' => true,
                    ]);
                    $role->tenant_id = $tenant?->getKey();
                    $role->save();
                }

                $resolved = $this->matcher->resolve($template['grants'], $keys);
                $alwaysFull = $roleKey === 'owner' || $roleKey === 'super_admin';
                $since = $role->permissions_synced_at;

                $attach = [];
                foreach ($resolved as $key => $scope) {
                    $perm = $byKey[$key];
                    if (! $isNew && ! $alwaysFull && $since !== null && $perm->created_at < $since) {
                        continue; // existed at last sync; respect tenant customisation
                    }
                    $attach[$perm->id] = ['scope' => $perm->supports_scope ? $scope : DataScope::ALL];
                }

                if ($attach !== []) {
                    $role->permissions()->syncWithoutDetaching($attach);
                }

                $role->forceFill(['permissions_synced_at' => now()])->save();
            }
        });
    }
}
