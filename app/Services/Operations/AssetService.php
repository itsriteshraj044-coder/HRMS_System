<?php

namespace App\Services\Operations;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Asset register: assign to an employee, return (with condition), status changes. */
class AssetService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function assign(Asset $asset, Employee $employee, string $on, ?string $expectedReturn, ?string $notes, User $by): AssetAssignment
    {
        return DB::transaction(function () use ($asset, $employee, $on, $expectedReturn, $notes, $by) {
            $locked = Asset::query()->whereKey($asset->id)->lockForUpdate()->first();
            if ($locked->status !== 'available') {
                throw ValidationException::withMessages(['employee_id' => __('assets.errors.not_available')]);
            }
            if (! $employee->isCurrent()) {
                throw ValidationException::withMessages(['employee_id' => __('assets.errors.not_current')]);
            }
            $a = AssetAssignment::create([
                'asset_id' => $asset->id, 'employee_id' => $employee->id, 'assigned_on' => $on, 'expected_return_on' => $expectedReturn,
                'condition_out' => $locked->condition, 'notes' => $notes, 'assigned_by_user_id' => $by->id,
            ]);
            $locked->forceFill(['status' => 'assigned'])->save();
            $this->audit->log('asset.assigned', $asset, new: ['employee' => $employee->employee_code]);

            return $a;
        });
    }

    public function return(Asset $asset, string $on, string $condition, ?string $notes): void
    {
        DB::transaction(function () use ($asset, $on, $condition, $notes) {
            $a = AssetAssignment::query()->where('asset_id', $asset->id)->whereNull('returned_on')->lockForUpdate()->first();
            if ($a === null) {
                throw ValidationException::withMessages(['action' => __('assets.errors.not_assigned')]);
            }
            $a->forceFill(['returned_on' => $on, 'condition_in' => $condition, 'notes' => trim(($a->notes ? $a->notes."\n" : '').($notes ?? '')) ?: null])->save();
            $asset->forceFill(['status' => in_array($condition, ['damaged', 'poor'], true) ? 'maintenance' : 'available', 'condition' => $condition])->save();
            $this->audit->log('asset.returned', $asset, new: ['condition' => $condition]);
        });
    }
}
