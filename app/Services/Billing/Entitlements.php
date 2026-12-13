<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * What a workspace is entitled to: modules (from its plan, with manual
 * platform overrides preserved), limits (tenant override → plan → unlimited)
 * and feature flags. Limit counters are registered by the modules that own
 * the counted records (employees, branches …) so enforcement is shared.
 */
class Entitlements
{
    /** Roles that do not count towards the administrator limit. */
    public const NON_ADMIN_ROLES = ['employee', 'intern', 'contractor'];

    /** @var array<string,Closure(Tenant):int> */
    private static array $counters = [];

    public function __construct(
        private readonly ModuleManager $modules,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public static function registerCounter(string $limit, Closure $counter): void
    {
        self::$counters[$limit] = $counter;
    }

    public function currentSubscription(Tenant $tenant): ?Subscription
    {
        return $this->context->bypass(fn () => Subscription::withoutTenancy()->with('plan')
            ->where('tenant_id', $tenant->id)->whereNull('ended_at')->latest('id')->first());
    }

    public function plan(Tenant $tenant): ?Plan
    {
        return $this->currentSubscription($tenant)?->plan;
    }

    /** Effective limit or null for unlimited. */
    public function limit(Tenant $tenant, string $key): ?int
    {
        if (! in_array($key, Plan::LIMITS, true)) {
            throw new \InvalidArgumentException("Unknown limit [{$key}].");
        }

        return $tenant->{$key} ?? $this->plan($tenant)?->{$key};
    }

    public function usage(Tenant $tenant, string $key): int
    {
        return match ($key) {
            'max_admins' => $this->adminCount($tenant),
            'storage_limit_mb' => (int) ceil($this->storageBytes($tenant) / 1048576),
            default => isset(self::$counters[$key]) ? (self::$counters[$key])($tenant) : 0,
        };
    }

    /** @return array<string,array{limit:?int,used:int}> */
    public function usageReport(Tenant $tenant): array
    {
        $out = [];
        foreach (Plan::LIMITS as $key) {
            $out[$key] = ['limit' => $this->limit($tenant, $key), 'used' => $this->usage($tenant, $key)];
        }

        return $out;
    }

    public function canAdd(Tenant $tenant, string $key, int $amount = 1): bool
    {
        $limit = $this->limit($tenant, $key);

        return $limit === null || $this->usage($tenant, $key) + $amount <= $limit;
    }

    /** @throws LimitExceeded */
    public function assertCanAdd(Tenant $tenant, string $key, int $amount = 1): void
    {
        if (! $this->canAdd($tenant, $key, $amount)) {
            throw new LimitExceeded($key, (int) $this->limit($tenant, $key));
        }
    }

    /** Uploads: would adding $bytes exceed the storage limit? */
    public function assertStorageFor(Tenant $tenant, int $bytes): void
    {
        $limit = $this->limit($tenant, 'storage_limit_mb');
        if ($limit !== null && $this->storageBytes($tenant) + $bytes > $limit * 1048576) {
            throw new LimitExceeded('storage_limit_mb', $limit);
        }
    }

    /**
     * Feature flags come from the plan. A workspace without a subscription is
     * licensed directly by the platform operator and is not feature-gated.
     */
    public function hasFeature(Tenant $tenant, string $feature): bool
    {
        $plan = $this->plan($tenant);

        return $plan === null || $plan->hasFeature($feature);
    }

    /**
     * Align module entitlements with the subscription's plan. Rows marked
     * "override" (set by hand in the platform panel) are never touched, and
     * dependencies of enabled overrides stay enabled.
     *
     * @return array{enabled:list<string>,disabled:list<string>}
     */
    public function syncModules(Tenant $tenant, Subscription $subscription): array
    {
        $plan = $subscription->plan;
        $wanted = array_values(array_unique(array_merge($plan->modules ?? [], $subscription->module_keys ?? [])));

        $desired = [];
        foreach ($wanted as $key) {
            if ($this->modules->catalogue()->has($key)) {
                foreach ($this->modules->dependencyClosure($key) as $k) {
                    $desired[$k] = true;
                }
            }
        }

        return DB::transaction(fn () => $this->context->bypass(function () use ($tenant, $desired) {
            $rows = TenantModule::withoutTenancy()->where('tenant_id', $tenant->id)->get()->keyBy('module_key');

            // Keep whatever enabled overrides need.
            $keep = $desired;
            foreach ($rows as $key => $row) {
                if ($row->source === 'override' && $row->is_enabled) {
                    foreach ($this->modules->dependencyClosure($key) as $k) {
                        $keep[$k] = true;
                    }
                }
            }

            $enabled = [];
            foreach (array_keys($desired) as $key) {
                $row = $rows->get($key);
                if ($row?->source === 'override') {
                    continue;
                }
                if ($row === null) {
                    $row = new TenantModule(['module_key' => $key]);
                    $row->tenant_id = $tenant->id;
                }
                if (! $row->exists || ! $row->is_enabled) {
                    $enabled[] = $key;
                }
                $row->fill(['is_enabled' => true, 'source' => 'plan', 'enabled_at' => $row->enabled_at ?? now(), 'disabled_at' => null])->save();
            }

            $disabled = [];
            foreach ($rows as $key => $row) {
                if ($row->is_enabled && $row->source !== 'override' && ! isset($keep[$key]) && ! $this->modules->catalogue()->get($key)?->is_core) {
                    $row->fill(['is_enabled' => false, 'disabled_at' => now()])->save();
                    $disabled[] = $key;
                }
            }

            $this->modules->forget($tenant);
            if ($enabled !== [] || $disabled !== []) {
                $this->audit->log('modules.plan_synced', $tenant, tenant: $tenant, new: ['enabled' => $enabled, 'disabled' => $disabled]);
            }

            return ['enabled' => $enabled, 'disabled' => $disabled];
        }));
    }

    private function adminCount(Tenant $tenant): int
    {
        return DB::table('tenant_memberships as m')
            ->where('m.tenant_id', $tenant->id)
            ->whereIn('m.status', ['active', 'invited'])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('membership_roles as mr')
                ->join('roles as r', 'r.id', '=', 'mr.role_id')
                ->whereColumn('mr.membership_id', 'm.id')
                ->where('r.tenant_id', $tenant->id)
                ->whereNotIn('r.key', self::NON_ADMIN_ROLES))
            ->count();
    }

    public function storageBytes(Tenant $tenant): int
    {
        $disk = TenantStorage::disk();
        $root = 'tenants/'.$tenant->public_id;
        if (! $disk->exists($root)) {
            return 0;
        }

        return (int) array_sum(array_map(fn ($f) => $disk->size($f), $disk->allFiles($root)));
    }
}
