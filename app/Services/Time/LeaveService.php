<?php

namespace App\Services\Time;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave years (aligned to the company's financial-year start month),
 * balances with proration, monthly accrual and carry-forward, day counting
 * that skips weekly offs and holidays, and the request → approve/reject →
 * cancel lifecycle. Quantities use bcmath at one decimal (half days).
 */
class LeaveService
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly TenantContext $context,
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    public function yearOf(Carbon $date): int
    {
        $start = $this->context->get()->financial_year_start_month ?: 1;

        return $date->month >= $start ? $date->year : $date->year - 1;
    }

    /** @return array{0:Carbon,1:Carbon} */
    public function yearRange(int $year): array
    {
        $startMonth = $this->context->get()->financial_year_start_month ?: 1;
        $start = Carbon::create($year, $startMonth, 1)->startOfDay();

        return [$start, $start->copy()->addYear()->subDay()];
    }

    /** Balance row for a year, created on first use (entitlement + carry-forward). */
    public function balance(Employee $employee, LeaveType $type, int $year): LeaveBalance
    {
        $existing = LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', $year)->first();
        if ($existing) {
            return $existing;
        }

        [$start, $end] = $this->yearRange($year);
        $entitled = '0.0';
        if (! $type->isUnlimited()) {
            $entitled = (string) $type->annual_quota;
            $joined = $employee->date_of_joining;
            if ($type->prorate_joiners && $joined && $joined->greaterThan($start) && $joined->lessThanOrEqualTo($end)) {
                $monthsLeft = 12 - $start->diffInMonths($joined->copy()->startOfMonth());
                $entitled = $this->roundHalf(bcdiv(bcmul($entitled, (string) $monthsLeft, 4), '12', 4));
            }
        }

        $carried = '0.0';
        if ($type->carry_forward) {
            $prev = LeaveBalance::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('year', $year - 1)->first();
            if ($prev) {
                $remaining = bcsub($prev->credited(), (string) $prev->used, 1);
                if (bccomp($remaining, '0', 1) > 0) {
                    $carried = $type->max_carry_forward !== null && bccomp($remaining, (string) $type->max_carry_forward, 1) > 0 ? (string) $type->max_carry_forward : $remaining;
                }
            }
        }

        return LeaveBalance::create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year,
            'entitled' => $entitled, 'carried_forward' => $carried,
        ]);
    }

    /**
     * Days still available (credited, accrued-to-date for monthly accrual,
     * minus used and pending). Null for unlimited types.
     */
    public function available(Employee $employee, LeaveType $type, int $year, ?Carbon $asOf = null, ?int $excludeRequestId = null): ?string
    {
        if ($type->isUnlimited()) {
            return null;
        }
        $b = $this->balance($employee, $type, $year);
        $entitled = (string) $b->entitled;
        if ($type->accrual === 'monthly') {
            [$start] = $this->yearRange($year);
            $asOf ??= now();
            $months = max(0, min(12, $start->diffInMonths($asOf->copy()->startOfMonth()) + 1));
            $entitled = $this->roundHalf(bcdiv(bcmul($entitled, (string) $months, 4), '12', 4));
        }
        $pending = (string) LeaveRequest::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)
            ->where('balance_year', $year)->where('status', LeaveRequest::PENDING)
            ->when($excludeRequestId, fn ($q) => $q->whereKeyNot($excludeRequestId))->sum('days');

        $credited = bcadd(bcadd($entitled, (string) $b->carried_forward, 1), (string) $b->adjusted, 1);

        return bcsub(bcsub($credited, (string) $b->used, 1), $this->roundHalf($pending), 1);
    }

    /** Working days in a request, honouring half days. */
    public function countDays(Employee $employee, Carbon $start, Carbon $end, bool $startHalf, bool $endHalf): string
    {
        $dates = $this->calendar->workingDates($employee, $start, $end);
        $days = (string) count($dates);
        if ($dates === []) {
            return '0.0';
        }
        $single = $start->isSameDay($end);
        if ($single && ($startHalf || $endHalf)) {
            return '0.5';
        }
        if ($startHalf && in_array($start->toDateString(), $dates, true)) {
            $days = bcsub($days, '0.5', 1);
        }
        if ($endHalf && in_array($end->toDateString(), $dates, true)) {
            $days = bcsub($days, '0.5', 1);
        }

        return bcadd($days, '0', 1);
    }

    /**
     * @param  array{leave_type_id:int,start_date:string,end_date:string,start_half?:bool,end_half?:bool,reason?:?string}  $data
     */
    public function apply(Employee $employee, array $data, bool $onBehalf = false): LeaveRequest
    {
        $type = LeaveType::query()->where('is_active', true)->findOrFail($data['leave_type_id']);
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();
        $startHalf = (bool) ($data['start_half'] ?? false);
        $endHalf = (bool) ($data['end_half'] ?? false);

        $fail = fn (string $field, string $key, array $p = []) => throw ValidationException::withMessages([$field => __('leave.errors.'.$key, $p)]);

        if (! $employee->isCurrent()) {
            $fail('employee_id', 'not_current');
        }
        if ($type->gender && $employee->gender !== $type->gender) {
            $fail('leave_type_id', 'gender');
        }
        if ($end->lessThan($start)) {
            $fail('end_date', 'end_before_start');
        }
        if (($startHalf || $endHalf) && ! $type->allow_half_day) {
            $fail('start_half', 'no_half_day');
        }
        $year = $this->yearOf($start);
        if ($this->yearOf($end) !== $year) {
            $fail('end_date', 'crosses_year');
        }
        if (! $onBehalf && $type->min_notice_days > 0 && $start->lessThan($this->calendar->today($employee)->addDays($type->min_notice_days))) {
            $fail('start_date', 'notice', ['days' => $type->min_notice_days]);
        }
        $days = $this->countDays($employee, $start, $end, $startHalf, $endHalf);
        if (bccomp($days, '0', 1) <= 0) {
            $fail('end_date', 'no_working_days');
        }
        if ($type->max_consecutive_days && bccomp($days, (string) $type->max_consecutive_days, 1) > 0) {
            $fail('end_date', 'max_consecutive', ['days' => $type->max_consecutive_days]);
        }
        $overlap = LeaveRequest::query()->where('employee_id', $employee->id)->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->exists();
        if ($overlap) {
            $fail('start_date', 'overlap');
        }
        $available = $this->available($employee, $type, $year, $start);
        if ($available !== null && ! $type->allow_negative && bccomp($available, $days, 1) < 0) {
            $fail('leave_type_id', 'insufficient', ['available' => $available, 'days' => $days]);
        }

        $request = LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id,
            'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(),
            'start_half' => $startHalf, 'end_half' => $endHalf, 'days' => $days, 'balance_year' => $year,
            'reason' => $data['reason'] ?? null, 'approver_employee_id' => $employee->reporting_manager_id,
        ]);
        $this->audit->log('leave.requested', $request, new: ['type' => $type->key, 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $days]);

        $summary = $type->name.': '.$start->toDateString().' → '.$end->toDateString().' ('.$days.')';
        $employee->loadMissing('manager.user', 'user');
        $requester = $employee->user ?? auth()->user();
        if ($requester && ($workflow = app(\App\Services\Workflow\WorkflowBindings::class)->workflowFor('leave'))) {
            // Approval follows the bound multi-step workflow; the completion handler applies the decision.
            app(\App\Services\Workflow\WorkflowService::class)->start($workflow, $request, $requester, $employee, $employee->display_name.' — '.$summary,
                ['days' => (float) $days, 'leave_type' => $type->key]);
        } else {
            $employee->manager?->user?->notify(new RequestSubmittedNotification('leave', $employee->display_name, $summary, route('tenant.leave.approvals', ['tenant' => $this->context->get()->slug])));
        }

        return $request;
    }

    public function approve(LeaveRequest $request, User $user, ?string $note = null): void
    {
        $this->decide($request, $user, true, $note);
    }

    public function reject(LeaveRequest $request, User $user, ?string $note = null): void
    {
        $this->decide($request, $user, false, $note);
    }

    private function decide(LeaveRequest $request, User $user, bool $approve, ?string $note): void
    {
        $employee = $request->employee;
        if ($employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('leave.errors.own_request')]);
        }
        abort_unless($this->scope->canSeeEmployee($user, 'leave.approve', $employee), 403);
        if (app(\App\Services\Workflow\WorkflowService::class)->pendingFor($request)) {
            throw ValidationException::withMessages(['action' => __('workflows.errors.follows_workflow')]);
        }
        $this->applyDecision($request, $user, $approve, $note);
    }

    /** Called by the workflow engine once the bound approval workflow finishes. */
    public function decideFromWorkflow(LeaveRequest $request, ?User $by, bool $approve, ?string $note): void
    {
        if ($request->status !== LeaveRequest::PENDING) {
            return;
        }
        try {
            $this->applyDecision($request, $by, $approve, $note);
        } catch (ValidationException) {
            // Balance no longer covers the request: reject instead of overdrawing.
            $this->applyDecision($request->fresh(), $by, false, __('leave.errors.insufficient_on_approval'));
        }
    }

    private function applyDecision(LeaveRequest $request, ?User $user, bool $approve, ?string $note): void
    {
        $employee = $request->employee;

        DB::transaction(function () use ($request, $user, $approve, $note, $employee) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== LeaveRequest::PENDING) {
                throw ValidationException::withMessages(['action' => __('leave.errors.already_decided')]);
            }
            if ($approve) {
                $type = $request->leaveType;
                $available = $this->available($employee, $type, $request->balance_year, $request->start_date, $request->id);
                if ($available !== null && ! $type->allow_negative && bccomp($available, (string) $request->days, 1) < 0) {
                    throw ValidationException::withMessages(['action' => __('leave.errors.insufficient', ['available' => $available, 'days' => $request->days])]);
                }
                $balance = $this->balance($employee, $type, $request->balance_year);
                $balance->forceFill(['used' => bcadd((string) $balance->used, (string) $request->days, 1)])->save();
                // Past or already-closed days become "on leave" unless the person actually worked.
                AttendanceRecord::query()->where('employee_id', $employee->id)
                    ->whereBetween('work_date', [$request->start_date->toDateString(), $request->end_date->toDateString().' 23:59:59'])
                    ->whereIn('status', ['absent', 'incomplete'])->update(['status' => 'on_leave', 'updated_at' => now()]);
            }
            $request->forceFill([
                'status' => $approve ? LeaveRequest::APPROVED : LeaveRequest::REJECTED,
                'decided_by_user_id' => $user?->id, 'decided_at' => now(), 'decision_note' => $note,
            ])->save();
        });

        $this->audit->log($approve ? 'leave.approved' : 'leave.rejected', $request, new: ['note' => $note]);
        $employee->user?->notify(new RequestDecidedNotification('leave', $approve,
            $request->leaveType->name.': '.$request->start_date->toDateString().' → '.$request->end_date->toDateString(), $note, route('tenant.leave.my', ['tenant' => $this->context->get()->slug])));
    }

    /** Requester cancels a pending request; HR (leave.manage) may cancel an approved one (balance restored). */
    public function cancel(LeaveRequest $request, User $user, bool $asManager = false): void
    {
        DB::transaction(function () use ($request, $user, $asManager) {
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            $own = $request->employee->user_id === $user->id;
            if ($request->status === LeaveRequest::PENDING && ($own || $asManager)) {
                // ok
            } elseif ($request->status === LeaveRequest::APPROVED && $asManager) {
                $balance = $this->balance($request->employee, $request->leaveType, $request->balance_year);
                $balance->forceFill(['used' => bcsub((string) $balance->used, (string) $request->days, 1)])->save();
                AttendanceRecord::query()->where('employee_id', $request->employee_id)->where('status', 'on_leave')->where('source', 'system')
                    ->whereBetween('work_date', [$request->start_date->toDateString(), $request->end_date->toDateString().' 23:59:59'])
                    ->update(['status' => 'absent', 'updated_at' => now()]);
            } else {
                throw ValidationException::withMessages(['action' => __('leave.errors.cannot_cancel')]);
            }
            $request->forceFill(['status' => LeaveRequest::CANCELLED, 'decided_by_user_id' => $user->id, 'decided_at' => now()])->save();
        });
        $this->audit->log('leave.cancelled', $request);
        app(\App\Services\Workflow\WorkflowService::class)->withdrawFor($request);
    }

    public function adjust(Employee $employee, LeaveType $type, int $year, string $delta, string $reason): LeaveBalance
    {
        $balance = $this->balance($employee, $type, $year);
        $old = (string) $balance->adjusted;
        $balance->forceFill(['adjusted' => bcadd($old, $delta, 1)])->save();
        $this->audit->log('leave.balance_adjusted', $balance, old: ['adjusted' => $old], new: ['adjusted' => (string) $balance->adjusted, 'reason' => $reason, 'employee' => $employee->employee_code, 'type' => $type->key]);

        return $balance;
    }

    /** Round to the nearest half day (half up). */
    public function roundHalf(string $value): string
    {
        $doubled = bcmul($value, '2', 4);
        $rounded = bcadd($doubled, str_starts_with($doubled, '-') ? '-0.5' : '0.5', 0);

        return bcdiv($rounded, '2', 1);
    }
}
