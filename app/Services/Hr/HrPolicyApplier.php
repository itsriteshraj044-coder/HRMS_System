<?php

namespace App\Services\Hr;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Str;

/**
 * Turns the HR policy snapshot taken at onboarding (tenant_settings
 * hr_policy.defaults) into real records. Each module registers a handler for
 * the parts it owns (departments/designations here; leave, shifts and
 * attendance rules in the time modules …). Applying is idempotent: existing
 * records with the same code are kept, and applied parts are remembered.
 */
class HrPolicyApplier
{
    /** @var array<string,Closure(array,Tenant):int> part => handler returning created count */
    private static array $handlers = [];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public static function register(string $part, Closure $handler): void
    {
        self::$handlers[$part] = $handler;
    }

    public static function registerDefaults(): void
    {
        self::register('departments', function (array $names) {
            $n = 0;
            foreach ($names as $name) {
                $n += self::firstOrCreateNamed(Department::class, (string) $name);
            }

            return $n;
        });
        self::register('designations', function (array $names) {
            $n = 0;
            foreach ($names as $i => $name) {
                $n += self::firstOrCreateNamed(Designation::class, (string) $name, ['level' => $i]);
            }

            return $n;
        });
        self::register('employee_categories', function (array $names, Tenant $tenant) {
            $row = TenantSetting::query()->firstOrNew(['group' => 'employees', 'key' => 'categories']);
            $row->tenant_id = $tenant->id;
            $row->value = array_values(array_unique(array_map('strval', $names)));
            $row->save();

            return count($names);
        });
    }

    /** @return list<string> parts in the snapshot that have a handler and were not applied yet */
    public function pendingParts(Tenant $tenant): array
    {
        $snapshot = $this->snapshot($tenant);
        if ($snapshot === null) {
            return [];
        }

        return array_values(array_filter(
            array_keys($snapshot['config'] ?? []),
            fn ($part) => isset(self::$handlers[$part]) && ! in_array($part, $this->applied($tenant), true),
        ));
    }

    /** @return array<string,int> part => records created */
    public function apply(Tenant $tenant): array
    {
        return $this->context->runAs($tenant, function () use ($tenant) {
            $snapshot = $this->snapshot($tenant);
            $result = [];
            foreach ($this->pendingParts($tenant) as $part) {
                $result[$part] = (self::$handlers[$part])((array) ($snapshot['config'][$part] ?? []), $tenant);
            }
            if ($result !== []) {
                $row = TenantSetting::query()->firstOrNew(['group' => 'hr_policy', 'key' => 'applied']);
                $row->tenant_id = $tenant->id;
                $row->value = array_values(array_unique([...$this->applied($tenant), ...array_keys($result)]));
                $row->save();
                $this->audit->log('hr_policy.applied', $tenant, tenant: $tenant, new: $result);
            }

            return $result;
        });
    }

    private function snapshot(Tenant $tenant): ?array
    {
        return $this->context->runAs($tenant, fn () => TenantSetting::query()->where('group', 'hr_policy')->where('key', 'defaults')->value('value'));
    }

    /** @return list<string> */
    private function applied(Tenant $tenant): array
    {
        return $this->context->runAs($tenant, fn () => (array) (TenantSetting::query()->where('group', 'hr_policy')->where('key', 'applied')->value('value') ?? []));
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    public static function firstOrCreateNamed(string $model, string $name, array $extra = []): int
    {
        $name = trim($name);
        if ($name === '' || $model::query()->where('name', $name)->exists()) {
            return 0;
        }
        $base = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)) ?: 'X', 10, ''));
        $code = $base;
        for ($i = 2; $model::query()->where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }
        $model::query()->create(['name' => $name, 'code' => $code] + $extra);

        return 1;
    }
}
