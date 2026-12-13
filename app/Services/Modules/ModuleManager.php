<?php

namespace App\Services\Modules;

use App\Models\Module;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-tenant module entitlements with dependency management.
 *
 * Disabling a module only flips the entitlement flag: data owned by the
 * module is never deleted, so re-enabling restores it intact.
 */
class ModuleManager
{
    /** @var array<int,array<string,bool>> tenant id => module key => enabled */
    private array $cache = [];

    /** @var Collection<string,Module>|null */
    private ?Collection $catalogue = null;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /** @return Collection<string,Module> */
    public function catalogue(): Collection
    {
        return $this->catalogue ??= Module::query()->orderBy('sort_order')->get()->keyBy('key');
    }

    public function isEnabled(string $key, ?Tenant $tenant = null): bool
    {
        $tenant ??= $this->context->get();
        if ($tenant === null) {
            return false;
        }

        $module = $this->catalogue()->get($key);
        if ($module === null) {
            return false;
        }

        return $this->entitlements($tenant)[$key] ?? false;
    }

    /**
     * Enabled for the tenant AND implemented in this build — used for
     * navigation and route access.
     */
    public function isUsable(string $key, ?Tenant $tenant = null): bool
    {
        return $this->isEnabled($key, $tenant) && (bool) $this->catalogue()->get($key)?->is_available;
    }

    /** @return list<string> */
    public function enabledKeys(Tenant $tenant): array
    {
        return array_keys(array_filter($this->entitlements($tenant)));
    }

    /**
     * Enable modules for a tenant. Missing dependencies are enabled too when
     * $withDependencies is true; otherwise a ModuleDependencyException is thrown.
     *
     * @param  list<string>  $keys
     * @return list<string> keys that were newly enabled
     */
    public function enable(Tenant $tenant, array $keys, bool $withDependencies = true, string $source = 'override'): array
    {
        $toEnable = [];
        foreach ($keys as $key) {
            foreach ($this->dependencyClosure($key) as $dep) {
                if ($dep !== $key && ! $withDependencies && ! $this->isEnabled($dep, $tenant) && ! in_array($dep, $keys, true)) {
                    throw ModuleDependencyException::missing($key, $dep);
                }
                $toEnable[$dep] = true;
            }
        }

        $changed = [];
        DB::transaction(function () use ($tenant, $toEnable, $source, &$changed) {
            $this->context->bypass(function () use ($tenant, $toEnable, $source, &$changed) {
                foreach (array_keys($toEnable) as $key) {
                    $row = TenantModule::withoutTenancy()->firstOrNew([
                        'tenant_id' => $tenant->getKey(),
                        'module_key' => $key,
                    ]);
                    if ($row->exists && $row->is_enabled) {
                        continue;
                    }
                    $row->tenant_id = $tenant->getKey();
                    $row->fill(['is_enabled' => true, 'source' => $source, 'enabled_at' => now(), 'disabled_at' => null])->save();
                    $changed[] = $key;
                }
            });
        });

        $this->forget($tenant);

        if ($changed !== []) {
            $this->audit->log('modules.enabled', $tenant, tenant: $tenant, new: ['modules' => $changed]);
        }

        return $changed;
    }

    /**
     * Disable modules. Core modules can never be disabled. If enabled
     * modules depend on a target, either cascade or refuse.
     *
     * @param  list<string>  $keys
     * @return list<string> keys that were disabled
     */
    public function disable(Tenant $tenant, array $keys, bool $cascade = false): array
    {
        $targets = [];
        foreach ($keys as $key) {
            $module = $this->catalogue()->get($key) ?? throw ModuleDependencyException::unknown($key);
            if ($module->is_core) {
                throw ModuleDependencyException::core($key);
            }
            $targets[$key] = true;
        }

        // Find enabled dependants, transitively.
        $enabled = $this->enabledKeys($tenant);
        do {
            $added = false;
            foreach ($enabled as $candidate) {
                if (isset($targets[$candidate])) {
                    continue;
                }
                foreach ($this->catalogue()->get($candidate)?->dependencyKeys() ?? [] as $dep) {
                    if (isset($targets[$dep])) {
                        if (! $cascade) {
                            throw ModuleDependencyException::requiredBy($dep, $candidate);
                        }
                        $targets[$candidate] = true;
                        $added = true;
                        break;
                    }
                }
            }
        } while ($added);

        $changed = [];
        $this->context->bypass(function () use ($tenant, $targets, &$changed) {
            foreach (array_keys($targets) as $key) {
                $updated = TenantModule::withoutTenancy()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('module_key', $key)
                    ->where('is_enabled', true)
                    ->update(['is_enabled' => false, 'disabled_at' => now(), 'updated_at' => now()]);
                if ($updated) {
                    $changed[] = $key;
                }
            }
        });

        $this->forget($tenant);

        if ($changed !== []) {
            $this->audit->log('modules.disabled', $tenant, tenant: $tenant, old: ['modules' => $changed]);
        }

        return $changed;
    }

    /**
     * Key plus all transitive dependencies (dependencies first).
     *
     * @return list<string>
     */
    public function dependencyClosure(string $key, array $trail = []): array
    {
        $module = $this->catalogue()->get($key) ?? throw ModuleDependencyException::unknown($key);

        if (in_array($key, $trail, true)) {
            throw ModuleDependencyException::circular([...$trail, $key]);
        }

        $out = [];
        foreach ($module->dependencyKeys() as $dep) {
            foreach ($this->dependencyClosure($dep, [...$trail, $key]) as $k) {
                $out[$k] = true;
            }
        }
        $out[$key] = true;

        return array_keys($out);
    }

    public function forget(?Tenant $tenant = null): void
    {
        if ($tenant === null) {
            $this->cache = [];
            $this->catalogue = null;

            return;
        }
        unset($this->cache[$tenant->getKey()]);
    }

    /** @return array<string,bool> */
    private function entitlements(Tenant $tenant): array
    {
        // Core modules always win over any stored row.
        return $this->cache[$tenant->getKey()] ??= array_merge(
            $this->context->bypass(fn () => TenantModule::withoutTenancy()
                ->where('tenant_id', $tenant->getKey())
                ->pluck('is_enabled', 'module_key')
                ->map(fn ($v) => (bool) $v)
                ->all()),
            $this->coreDefaults(),
        );
    }

    /** Core modules are always on. @return array<string,bool> */
    private function coreDefaults(): array
    {
        return $this->catalogue()->filter->is_core->map(fn () => true)->all();
    }
}
