<?php

namespace App\Services\Access;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Record-level visibility from a permission's data scope:
 *
 *   own        — the user's own employee record
 *   team       — own + everyone reporting to them, directly or indirectly
 *   department — own + their department and its sub-departments
 *   branch     — own + their branch
 *   all        — every record in the tenant
 *
 * Works on any query over employees, or any model with an employee_id
 * column (leave requests, attendance, payslips …) via applyByEmployee().
 */
class RecordScope
{
    /** @var array<string,list<int>|null> */
    private array $cache = [];

    public function __construct(
        private readonly TenantAccess $access,
        private readonly TenantContext $context,
    ) {}

    /** The signed-in user's employee record in the active tenant. */
    public function employeeFor(?User $user): ?Employee
    {
        if ($user === null || ! $this->context->check()) {
            return null;
        }

        return Employee::query()->where('user_id', $user->id)->first();
    }

    /**
     * Ids of employees visible to $user for $permission, or null for "all".
     * An empty list means nothing is visible.
     *
     * @return list<int>|null
     */
    public function visibleEmployeeIds(User $user, string $permission): ?array
    {
        $key = $this->context->id().':'.$user->id.':'.$permission;
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $scope = $this->access->scope($user, $permission);
        if ($scope === null) {
            return $this->cache[$key] = [];
        }
        if ($scope === DataScope::ALL) {
            return $this->cache[$key] = null;
        }

        $me = $this->employeeFor($user);
        if ($me === null) {
            return $this->cache[$key] = [];
        }

        $ids = match ($scope) {
            DataScope::OWN => [$me->id],
            DataScope::TEAM => [$me->id, ...$this->reportIds($me)],
            DataScope::DEPARTMENT => $me->department_id
                ? [$me->id, ...Employee::query()->whereIn('department_id', $me->department()->first()->descendantIdsWithSelf())->pluck('id')->all()]
                : [$me->id],
            DataScope::BRANCH => $me->branch_id
                ? [$me->id, ...Employee::query()->where('branch_id', $me->branch_id)->pluck('id')->all()]
                : [$me->id],
            default => [$me->id],
        };

        return $this->cache[$key] = array_values(array_unique(array_map('intval', $ids)));
    }

    /** Restrict an employees query. */
    public function applyToEmployees(Builder $query, User $user, string $permission): Builder
    {
        $ids = $this->visibleEmployeeIds($user, $permission);

        return $ids === null ? $query : $query->whereIn($query->getModel()->getTable().'.id', $ids ?: [0]);
    }

    /** Restrict a query over a model with an employee_id column. */
    public function applyByEmployee(Builder $query, User $user, string $permission, string $column = 'employee_id'): Builder
    {
        $ids = $this->visibleEmployeeIds($user, $permission);

        return $ids === null ? $query : $query->whereIn($column, $ids ?: [0]);
    }

    public function canSeeEmployee(User $user, string $permission, Employee|int $employee): bool
    {
        $ids = $this->visibleEmployeeIds($user, $permission);
        $id = $employee instanceof Employee ? $employee->id : $employee;

        return $ids === null || in_array($id, $ids, true);
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /**
     * Direct and indirect reports (cycle-safe).
     *
     * @return list<int>
     */
    public function reportIds(Employee $manager): array
    {
        $byManager = Employee::query()->whereNotNull('reporting_manager_id')->get(['id', 'reporting_manager_id'])->groupBy('reporting_manager_id');
        $out = [];
        $stack = [$manager->id];
        while ($stack !== []) {
            $id = array_pop($stack);
            foreach ($byManager->get($id, collect()) as $row) {
                if (! isset($out[$row->id]) && $row->id !== $manager->id) {
                    $out[$row->id] = true;
                    $stack[] = $row->id;
                }
            }
        }

        return array_keys($out);
    }
}
