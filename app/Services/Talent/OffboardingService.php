<?php

namespace App\Services\Talent;

use App\Models\Employee;
use App\Models\FinalSettlement;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\Reimbursement;
use App\Models\Resignation;
use App\Models\User;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Hr\EmployeeService;
use App\Services\Modules\ModuleManager;
use App\Services\Payroll\SalaryService;
use App\Services\Time\LeaveService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resignation → acceptance (notice period + offboarding checklist) →
 * exit interview → full & final settlement (pre-filled, editable,
 * approved, paid). The settlement pre-fill is a starting point for HR, not
 * a statutory computation.
 */
class OffboardingService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    public function resign(Employee $employee, string $lastDay, string $reason): Resignation
    {
        if (! in_array($employee->status, ['probation', 'active'], true)) {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.cannot_resign')]);
        }
        if (Resignation::query()->where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.pending_resignation')]);
        }
        $r = Resignation::create(['employee_id' => $employee->id, 'submitted_on' => now()->toDateString(), 'requested_last_day' => $lastDay, 'reason' => $reason]);
        $this->audit->log('resignation.submitted', $r);
        $employee->loadMissing('manager.user');
        $employee->manager?->user?->notify(new RequestSubmittedNotification('resignation', $employee->display_name, __('lifecycle.last_day').' '.$lastDay,
            route('tenant.lifecycle.resignations', ['tenant' => $this->context->get()->slug])));

        return $r;
    }

    public function decide(Resignation $r, User $user, bool $accept, ?string $lastDay, ?string $note): void
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.decided')]);
        }
        if ($r->employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.own')]);
        }
        abort_unless($this->scope->canSeeEmployee($user, 'offboarding.manage', $r->employee), 403);

        DB::transaction(function () use ($r, $user, $accept, $lastDay, $note) {
            $final = $lastDay ?: $r->requested_last_day->toDateString();
            $r->forceFill(['status' => $accept ? 'accepted' : 'rejected', 'approved_last_day' => $accept ? $final : null, 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            if ($accept) {
                app(EmployeeService::class)->startNotice($r->employee, $r->submitted_on->toDateString(), $final, $r->reason);
                app(ChecklistService::class)->startDefault($r->employee->fresh(), 'offboarding');
            }
        });
        $this->audit->log($accept ? 'resignation.accepted' : 'resignation.rejected', $r);
        $r->employee->user?->notify(new RequestDecidedNotification('resignation', $accept, $r->requested_last_day->toDateString(), $note,
            route('tenant.lifecycle.my', ['tenant' => $this->context->get()->slug])));
    }

    public function withdraw(Resignation $r): void
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.decided')]);
        }
        $r->forceFill(['status' => 'withdrawn'])->save();
    }

    /**
     * Pre-fill: salary for the final month's days (monthly gross ÷ 30 ×
     * days), leave encashment for carry-forward leave types (daily gross),
     * pending reimbursements, minus outstanding loans.
     *
     * @return list<array{label:string,type:string,amount_minor:int}>
     */
    public function prefill(Employee $employee, Carbon $lastDay): array
    {
        $items = [];
        $salary = app(ModuleManager::class)->isUsable('payroll') ? app(SalaryService::class)->current($employee, $lastDay) : null;
        if ($salary) {
            $gross = $salary->monthlyTotal('earning');
            $daily = Money::ratio($gross, 1, 30);
            $days = min(30, $lastDay->day);
            $items[] = ['label' => __('lifecycle.settlement.salary_days', ['days' => $days]), 'type' => 'earning', 'amount_minor' => $daily * $days];

            if (app(ModuleManager::class)->isUsable('leave')) {
                $leave = app(LeaveService::class);
                $year = $leave->yearOf($lastDay);
                foreach (LeaveType::query()->where('is_active', true)->where('is_paid', true)->where('carry_forward', true)->whereNotNull('annual_quota')->get() as $type) {
                    $available = $leave->available($employee, $type, $year, $lastDay);
                    if ($available !== null && bccomp($available, '0', 1) > 0) {
                        $items[] = ['label' => __('lifecycle.settlement.encashment', ['type' => $type->name, 'days' => $available]), 'type' => 'earning',
                            'amount_minor' => Money::ratio($daily, bcmul($available, '10', 0), 10)];
                    }
                }
            }
        }
        foreach (Reimbursement::query()->where('employee_id', $employee->id)->where('status', 'pending')->get() as $r) {
            $items[] = ['label' => __('lifecycle.settlement.reimbursement'), 'type' => 'earning', 'amount_minor' => $r->amount_minor];
        }
        foreach (Loan::query()->where('employee_id', $employee->id)->where('status', 'approved')->where('outstanding_minor', '>', 0)->get() as $loan) {
            $items[] = ['label' => __('lifecycle.settlement.loan', ['kind' => __('loans.kinds.'.$loan->kind)]), 'type' => 'deduction', 'amount_minor' => $loan->outstanding_minor];
        }

        return $items;
    }

    /** @param list<array{label:string,type:string,amount_minor:int}> $items */
    public function saveSettlement(Employee $employee, string $lastDay, string $currency, array $items, ?string $notes, ?FinalSettlement $existing = null): FinalSettlement
    {
        if ($existing && $existing->status !== 'draft') {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.settlement_locked')]);
        }
        $net = (int) collect($items)->sum(fn ($i) => $i['type'] === 'earning' ? $i['amount_minor'] : -$i['amount_minor']);
        $s = $existing ?? new FinalSettlement(['employee_id' => $employee->id]);
        $s->fill(['last_working_day' => $lastDay, 'currency' => strtoupper($currency), 'items' => array_values($items), 'net_minor' => $net, 'notes' => $notes])->save();
        $this->audit->log('settlement.saved', $s, new: ['employee' => $employee->employee_code]);

        return $s;
    }

    public function approveSettlement(FinalSettlement $s, User $user): void
    {
        if ($s->status !== 'draft') {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.settlement_locked')]);
        }
        $s->forceFill(['status' => 'approved', 'approved_by_user_id' => $user->id, 'approved_at' => now()])->save();
        $this->audit->log('settlement.approved', $s);
    }

    /** Paying the settlement settles the loans and reimbursements it included. */
    public function paySettlement(FinalSettlement $s): void
    {
        if ($s->status !== 'approved') {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.settlement_not_approved')]);
        }
        DB::transaction(function () use ($s) {
            Loan::query()->where('employee_id', $s->employee_id)->where('status', 'approved')->update(['outstanding_minor' => 0, 'status' => 'closed']);
            Reimbursement::query()->where('employee_id', $s->employee_id)->where('status', 'pending')->update(['status' => 'paid', 'method' => 'bank_transfer', 'reference' => 'settlement:'.$s->id, 'paid_at' => now()]);
            $s->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        });
        $this->audit->log('settlement.paid', $s);
    }
}
