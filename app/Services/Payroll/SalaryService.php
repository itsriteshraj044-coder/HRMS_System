<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\SalaryComponent;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Salary revisions. HR enters monthly amounts for fixed components;
 * percentage components are derived (of basic, then of gross) and the
 * whole breakdown is snapshotted on the revision so later component edits
 * never change history.
 */
class SalaryService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<int,int>  $fixedMonthly  component id => monthly minor amount (fixed components)
     * @return list<array{component_id:int,code:string,name:string,type:string,monthly_minor:int,taxable:bool,prorate:bool}>
     */
    public function breakdown(array $fixedMonthly): array
    {
        $components = SalaryComponent::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $basic = $components->firstWhere('is_basic', true);
        if ($basic === null) {
            throw ValidationException::withMessages(['components' => __('payroll.errors.no_basic')]);
        }
        $basicAmount = (int) ($fixedMonthly[$basic->id] ?? 0);
        if ($basicAmount <= 0) {
            throw ValidationException::withMessages(['components.'.$basic->id => __('payroll.errors.basic_required')]);
        }

        $line = fn (SalaryComponent $c, int $amount) => [
            'component_id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'type' => $c->type,
            'monthly_minor' => max(0, $amount), 'taxable' => $c->taxable, 'prorate' => $c->prorate,
        ];
        $out = [];
        // 1. Fixed amounts and % of basic.
        foreach ($components as $c) {
            $amount = match ($c->calculation) {
                'fixed' => (int) ($fixedMonthly[$c->id] ?? 0),
                'percent_of_basic' => Money::basisPoints($basicAmount, $c->percent_bp),
                default => null,
            };
            if ($amount !== null && $amount > 0) {
                $out[$c->id] = $line($c, $amount);
            }
        }
        // 2. % of gross (gross = earnings so far).
        $gross = collect($out)->where('type', 'earning')->sum('monthly_minor');
        foreach ($components->where('calculation', 'percent_of_gross') as $c) {
            $amount = Money::basisPoints((int) $gross, $c->percent_bp);
            if ($amount > 0) {
                $out[$c->id] = $line($c, $amount);
            }
        }

        return array_values($out);
    }

    public function revise(Employee $employee, string $currency, string $effectiveFrom, array $fixedMonthly, ?string $remarks = null): EmployeeSalary
    {
        $components = $this->breakdown($fixedMonthly);
        $earnings = collect($components)->where('type', 'earning')->sum('monthly_minor');
        $employer = collect($components)->where('type', 'employer_contribution')->sum('monthly_minor');
        $deductions = collect($components)->where('type', 'deduction')->sum('monthly_minor');
        if ($deductions > $earnings) {
            throw ValidationException::withMessages(['components' => __('payroll.errors.negative_net')]);
        }

        $salary = EmployeeSalary::create([
            'employee_id' => $employee->id,
            'currency' => strtoupper($currency),
            'annual_ctc_minor' => ($earnings + $employer) * 12,
            'effective_from' => Carbon::parse($effectiveFrom)->toDateString(),
            'components' => $components,
            'remarks' => $remarks,
        ]);
        // Never log amounts: salary data is sensitive.
        $this->audit->log('salary.revised', $salary, new: ['employee' => $employee->employee_code, 'effective_from' => $salary->effective_from->toDateString()]);

        return $salary;
    }

    public function current(Employee $employee, ?Carbon $on = null): ?EmployeeSalary
    {
        return EmployeeSalary::query()->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', ($on ?? now())->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('id')->first();
    }
}
