<?php

namespace App\Services\Payroll;

use App\Models\AttendanceRecord;
use App\Models\BenefitEnrollment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Reimbursement;
use App\Models\TenantSetting;
use App\Models\User;
use App\Notifications\Hr\PayslipAvailableNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Services\Time\WorkCalendar;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payroll cycle: draft → processed (re-processable) → approved (locked) →
 * paid (loan repayments and reimbursements settled, employees notified),
 * or cancelled before payment.
 *
 * Per employee: payable days = working days employed in the period − loss
 * of pay (approved unpaid leave, and absences when enabled). Components
 * marked "prorate" scale by payable ÷ the month's working days. One-off
 * adjustments, reimbursements, loan instalments and benefit contributions
 * are added. No statutory tax rule pack is bundled: configure tax as a
 * deduction component.
 */
class PayrollService
{
    /** Active statutory rule pack for the run being processed (null = none). */
    private ?\App\Models\PayrollRulePack $rulePack = null;

    public function __construct(
        private readonly SalaryService $salaries,
        private readonly WorkCalendar $calendar,
        private readonly TenantContext $context,
        private readonly ModuleManager $modules,
        private readonly AuditLogger $audit,
    ) {}

    public function createRun(string $period, string $currency): PayrollRun
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw ValidationException::withMessages(['period' => __('payroll.errors.period')]);
        }
        $currency = strtoupper($currency);
        if (PayrollRun::query()->where('period', $period)->where('currency', $currency)->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['period' => __('payroll.errors.run_exists')]);
        }
        // A cancelled run for the same period/currency is replaced.
        PayrollRun::query()->where('period', $period)->where('currency', $currency)->where('status', 'cancelled')->delete();
        $start = Carbon::createFromFormat('Y-m-d', $period.'-01')->startOfDay();
        $run = PayrollRun::create(['period' => $period, 'currency' => $currency, 'period_start' => $start->toDateString(), 'period_end' => $start->copy()->endOfMonth()->toDateString()]);
        $this->audit->log('payroll.run_created', $run, new: ['period' => $period, 'currency' => $currency]);

        return $run;
    }

    /** (Re)compute every payslip of an editable run. */
    public function process(PayrollRun $run): PayrollRun
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['action' => __('payroll.errors.locked')]);
        }
        $start = Carbon::parse($run->period_start->toDateString());
        $end = Carbon::parse($run->period_end->toDateString());

        DB::transaction(function () use ($run, $start, $end) {
            Payslip::query()->where('payroll_run_id', $run->id)->delete();
            Reimbursement::query()->where('status', 'scheduled')->where('reference', 'run:'.$run->id)->update(['status' => 'pending', 'reference' => null, 'method' => null]);
            PayrollAdjustment::query()->where('payroll_run_id', $run->id)->update(['payroll_run_id' => null]);
            $this->calendar->flush();

            $employees = Employee::query()->with('branch', 'department', 'designation')
                ->whereDate('date_of_joining', '<=', $end->toDateString())
                ->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start->toDateString()))
                ->whereNotIn('status', ['inactive'])
                ->get();

            $totals = ['count' => 0, 'gross' => 0, 'deductions' => 0, 'net' => 0, 'employer' => 0];
            $this->rulePack = app(RulePackEngine::class)->activeFor($run->currency, $end);
            foreach ($employees as $employee) {
                $salary = $this->salaries->current($employee, $end);
                if ($salary === null || $salary->currency !== $run->currency) {
                    continue;
                }
                $slip = $this->payslipFor($run, $employee, $salary->components, $start, $end);
                $totals['count']++;
                $totals['gross'] += $slip->gross_minor;
                $totals['deductions'] += $slip->deductions_minor;
                $totals['net'] += $slip->net_minor;
                $totals['employer'] += $slip->gross_minor + $slip->employer_contributions_minor;
            }

            $run->forceFill([
                'status' => 'processed', 'processed_at' => now(), 'employee_count' => $totals['count'],
                'gross_minor' => $totals['gross'], 'deductions_minor' => $totals['deductions'],
                'net_minor' => $totals['net'], 'employer_cost_minor' => $totals['employer'],
            ])->save();
        });
        $this->audit->log('payroll.processed', $run, new: ['employees' => $run->employee_count]);

        return $run;
    }

    private function payslipFor(PayrollRun $run, Employee $employee, array $components, Carbon $start, Carbon $end): Payslip
    {
        $monthDays = count($this->calendar->workingDates($employee, $start, $end));
        $from = $employee->date_of_joining->greaterThan($start) ? Carbon::parse($employee->date_of_joining->toDateString()) : $start->copy();
        $to = $employee->exit_date && $employee->exit_date->lessThan($end) ? Carbon::parse($employee->exit_date->toDateString()) : $end->copy();
        $employedDays = count($this->calendar->workingDates($employee, $from, $to));
        $lop = $this->lossOfPayDays($employee, $from, $to);
        $payable = bcsub((string) $employedDays, $lop, 1);
        if (bccomp($payable, '0', 1) < 0) {
            $payable = '0.0';
        }

        $items = [];
        foreach ($components as $c) {
            $amount = (int) $c['monthly_minor'];
            if (($c['prorate'] ?? true) && $monthDays > 0 && bccomp($payable, (string) $monthDays, 1) !== 0) {
                $amount = Money::ratio($amount, bcmul($payable, '10', 0), $monthDays * 10);
            }
            if ($amount > 0) {
                $items[] = ['code' => $c['code'], 'name' => $c['name'], 'type' => $c['type'], 'amount_minor' => $amount, 'source' => 'salary'];
            }
        }

        foreach (PayrollAdjustment::query()->where('employee_id', $employee->id)->where('period', $run->period)->whereNull('payroll_run_id')->get() as $adj) {
            $items[] = ['code' => 'ADJ'.$adj->id, 'name' => $adj->label, 'type' => $adj->type, 'amount_minor' => $adj->amount_minor, 'source' => 'adjustment', 'source_id' => $adj->id];
            $adj->forceFill(['payroll_run_id' => $run->id])->save();
        }

        if ($this->modules->isUsable('reimbursements')) {
            foreach (Reimbursement::query()->where('employee_id', $employee->id)->where('status', 'pending')->where('currency', $run->currency)->get() as $r) {
                $items[] = ['code' => 'RMB'.$r->id, 'name' => __('payroll.items.reimbursement'), 'type' => 'earning', 'amount_minor' => $r->amount_minor, 'source' => 'reimbursement', 'source_id' => $r->id, 'non_taxable' => true];
                $r->forceFill(['status' => 'scheduled', 'method' => 'payroll', 'reference' => 'run:'.$run->id])->save();
            }
        }

        if ($this->modules->isUsable('loans')) {
            $loans = Loan::query()->where('employee_id', $employee->id)->where('status', 'approved')->where('currency', $run->currency)
                ->where('outstanding_minor', '>', 0)->where('start_period', '<=', $run->period)->get();
            foreach ($loans as $loan) {
                $emi = min($loan->emi_minor, $loan->outstanding_minor);
                $items[] = ['code' => 'LOAN'.$loan->id, 'name' => __('payroll.items.loan', ['kind' => __('loans.kinds.'.$loan->kind)]), 'type' => 'deduction', 'amount_minor' => $emi, 'source' => 'loan', 'source_id' => $loan->id];
            }
        }

        if ($this->modules->isUsable('benefits')) {
            $enrollments = BenefitEnrollment::query()->with('plan')->where('employee_id', $employee->id)->where('status', 'enrolled')
                ->whereDate('start_date', '<=', $end->toDateString())
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString()))->get();
            foreach ($enrollments as $en) {
                if ($en->plan?->currency !== $run->currency) {
                    continue;
                }
                if ($en->plan->employee_contribution_minor > 0) {
                    $items[] = ['code' => 'BEN'.$en->plan->id, 'name' => $en->plan->name, 'type' => 'deduction', 'amount_minor' => $en->plan->employee_contribution_minor, 'source' => 'benefit'];
                }
                if ($en->plan->employer_contribution_minor > 0) {
                    $items[] = ['code' => 'BENER'.$en->plan->id, 'name' => $en->plan->name, 'type' => 'employer_contribution', 'amount_minor' => $en->plan->employer_contribution_minor, 'source' => 'benefit'];
                }
            }
        }

        if ($this->rulePack) {
            foreach (app(RulePackEngine::class)->apply($this->rulePack, $items) as $line) {
                $items[] = $line;
            }
        }

        $gross = (int) collect($items)->where('type', 'earning')->sum('amount_minor');
        $deductions = (int) collect($items)->where('type', 'deduction')->sum('amount_minor');
        $employer = (int) collect($items)->where('type', 'employer_contribution')->sum('amount_minor');

        $slip = new Payslip([
            'payroll_run_id' => $run->id, 'employee_id' => $employee->id, 'currency' => $run->currency,
            'working_days' => (string) $monthDays, 'payable_days' => $payable, 'lop_days' => $lop,
            'gross_minor' => $gross, 'deductions_minor' => $deductions, 'net_minor' => $gross - $deductions,
            'employer_contributions_minor' => $employer, 'items' => $items,
            'employee_snapshot' => [
                'code' => $employee->employee_code, 'name' => $employee->display_name,
                'department' => $employee->department?->name, 'designation' => $employee->designation?->name,
                'branch' => $employee->branch?->name, 'joined' => $employee->date_of_joining->toDateString(),
                'bank' => $employee->bank_name, 'account' => Employee::mask($employee->bank_account_number),
            ],
        ]);
        $slip->save();

        return $slip;
    }

    /** Approved unpaid leave + (optionally) absences inside [from, to]. */
    public function lossOfPayDays(Employee $employee, Carbon $from, Carbon $to): string
    {
        $lop = '0.0';
        if ($this->modules->isUsable('leave')) {
            $requests = LeaveRequest::query()->with('leaveType')->where('employee_id', $employee->id)->where('status', 'approved')
                ->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())
                ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))->get();
            foreach ($requests as $r) {
                $s = $r->start_date->greaterThan($from) ? Carbon::parse($r->start_date->toDateString()) : $from->copy();
                $e = $r->end_date->lessThan($to) ? Carbon::parse($r->end_date->toDateString()) : $to->copy();
                $days = (string) count($this->calendar->workingDates($employee, $s, $e));
                if ($r->start_half && $r->start_date->greaterThanOrEqualTo($from)) {
                    $days = bcsub($days, '0.5', 1);
                }
                if ($r->end_half && $r->end_date->lessThanOrEqualTo($to)) {
                    $days = bcsub($days, '0.5', 1);
                }
                $lop = bcadd($lop, $days, 1);
            }
        }
        $absentCounts = (bool) (TenantSetting::query()->where('group', 'payroll')->where('key', 'lop_from_absence')->value('value') ?? true);
        if ($absentCounts && $this->modules->isUsable('attendance')) {
            $rows = AttendanceRecord::query()->where('employee_id', $employee->id)
                ->whereBetween('work_date', [$from->toDateString(), $to->toDateString().' 23:59:59'])
                ->whereIn('status', ['absent', 'half_day'])->pluck('status');
            foreach ($rows as $status) {
                $lop = bcadd($lop, $status === 'absent' ? '1' : '0.5', 1);
            }
        }

        return $lop;
    }

    public function approve(PayrollRun $run, User $user): void
    {
        if ($run->status !== 'processed') {
            throw ValidationException::withMessages(['action' => __('payroll.errors.not_processed')]);
        }
        if (Payslip::query()->where('payroll_run_id', $run->id)->where('net_minor', '<', 0)->exists()) {
            throw ValidationException::withMessages(['action' => __('payroll.errors.negative_slips')]);
        }
        $run->forceFill(['status' => 'approved', 'approved_by_user_id' => $user->id, 'approved_at' => now()])->save();
        $this->audit->log('payroll.approved', $run);
    }

    /** Record payment: settle loans and reimbursements, notify employees. */
    public function markPaid(PayrollRun $run): void
    {
        if ($run->status !== 'approved') {
            throw ValidationException::withMessages(['action' => __('payroll.errors.not_approved')]);
        }
        $slips = Payslip::query()->with('employee.user')->where('payroll_run_id', $run->id)->get();
        DB::transaction(function () use ($run, $slips) {
            foreach ($slips as $slip) {
                foreach ($slip->items as $item) {
                    if (($item['source'] ?? null) === 'loan') {
                        $loan = Loan::query()->lockForUpdate()->find($item['source_id']);
                        if ($loan) {
                            LoanRepayment::create(['loan_id' => $loan->id, 'payroll_run_id' => $run->id, 'period' => $run->period, 'amount_minor' => $item['amount_minor'], 'method' => 'payroll', 'paid_at' => now()]);
                            $outstanding = max(0, $loan->outstanding_minor - $item['amount_minor']);
                            $loan->forceFill(['outstanding_minor' => $outstanding, 'status' => $outstanding === 0 ? 'closed' : $loan->status])->save();
                        }
                    }
                    if (($item['source'] ?? null) === 'reimbursement') {
                        Reimbursement::query()->whereKey($item['source_id'])->update(['status' => 'paid', 'paid_at' => now()]);
                        $claimId = Reimbursement::query()->whereKey($item['source_id'])->value('expense_claim_id');
                        if ($claimId) {
                            \App\Models\ExpenseClaim::query()->whereKey($claimId)->update(['status' => 'reimbursed']);
                        }
                    }
                }
            }
            $run->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        });
        $this->audit->log('payroll.paid', $run, new: ['net' => $run->net_minor]);

        $slug = $this->context->get()->slug;
        foreach ($slips as $slip) {
            if ($slip->employee?->user) {
                $slip->employee->user->notify(new PayslipAvailableNotification($run->period, route('tenant.payslips.show', ['tenant' => $slug, 'payslip' => $slip->public_id])));
                $slip->forceFill(['emailed_at' => now()])->save();
            }
        }
    }

    public function cancel(PayrollRun $run): void
    {
        if (in_array($run->status, ['paid', 'cancelled'], true)) {
            throw ValidationException::withMessages(['action' => __('payroll.errors.cannot_cancel')]);
        }
        DB::transaction(function () use ($run) {
            Reimbursement::query()->where('status', 'scheduled')->where('reference', 'run:'.$run->id)->update(['status' => 'pending', 'reference' => null, 'method' => null]);
            PayrollAdjustment::query()->where('payroll_run_id', $run->id)->update(['payroll_run_id' => null]);
            Payslip::query()->where('payroll_run_id', $run->id)->delete();
            $run->forceFill(['status' => 'cancelled'])->save();
        });
        $this->audit->log('payroll.cancelled', $run);
    }
}
