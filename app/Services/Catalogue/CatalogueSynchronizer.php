<?php

namespace App\Services\Catalogue;

use App\Models\Industry;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Tenant;
use App\Services\Access\RoleTemplateSynchronizer;
use App\Services\Modules\ModuleManager;
use Illuminate\Support\Facades\DB;

/**
 * Syncs the code-defined catalogues (database/data/*.php) into the database.
 * Idempotent: safe to run on every deployment.
 */
class CatalogueSynchronizer
{
    public function __construct(
        private readonly RoleTemplateSynchronizer $roles,
        private readonly ModuleManager $modules,
    ) {}

    /** @return array<string,int> counts */
    public function sync(bool $overwriteIndustries = false): array
    {
        return DB::transaction(function () use ($overwriteIndustries) {
            $counts = [
                'modules' => $this->syncModules(),
                'permissions' => $this->syncPermissions(),
                'industries' => $this->syncIndustries($overwriteIndustries),
            ];

            $this->roles->syncPlatformRoles();

            $tenants = 0;
            Tenant::query()->select(['id', 'public_id', 'slug'])->chunkById(100, function ($chunk) use (&$tenants) {
                foreach ($chunk as $tenant) {
                    $this->roles->syncTenantRoles($tenant);
                    $tenants++;
                }
            });
            $counts['tenants_synced'] = $tenants;

            $this->modules->forget();

            return $counts;
        });
    }

    private function syncModules(): int
    {
        $i = 0;
        foreach (require database_path('data/modules.php') as $key => [$name, $category, $deps, $core, $available, $icon, $description]) {
            Module::query()->updateOrCreate(['key' => $key], [
                'name' => $name,
                'category' => $category,
                'dependencies' => $deps,
                'is_core' => $core,
                'is_available' => $available,
                'icon' => $icon,
                'description' => $description,
                'sort_order' => ++$i,
            ]);
        }

        return $i;
    }

    private function syncPermissions(): int
    {
        $n = 0;
        foreach (require database_path('data/permissions.php') as $guard => $groups) {
            foreach ($groups as $group => $perms) {
                foreach ($perms as $key => [$label, $module, $scoped]) {
                    Permission::query()->updateOrCreate(['guard' => $guard, 'key' => $key], [
                        'group' => $group,
                        'label' => $label,
                        'module_key' => $module,
                        'supports_scope' => $scoped,
                    ]);
                    $n++;
                }
            }
        }

        return $n;
    }

    private function syncIndustries(bool $overwrite): int
    {
        $i = 0;
        foreach (require database_path('data/industries.php') as $key => $def) {
            $existing = Industry::query()->where('key', $key)->first();
            $attributes = [
                'name' => $def['name'],
                'description' => $def['description'],
                'icon' => $def['icon'],
                'config' => $def['config'],
                'is_system' => true,
                'sort_order' => ++$i,
            ];

            if ($existing === null) {
                Industry::query()->create(['key' => $key] + $attributes);
            } elseif ($overwrite) {
                $existing->update($attributes);
            }
            // Otherwise keep Super Admin edits to system templates.
        }

        return $i;
    }
}
