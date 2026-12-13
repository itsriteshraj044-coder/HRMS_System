<?php

namespace App\Services\Time;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRegularization;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Tenant;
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
 * Punches, computed attendance metrics, manual entries, regularisation and
 * the nightly day-close that marks absences, leave, holidays and weekly offs.
 */
class AttendanceService
{
    public function __construct(
        private readonly WorkCalendar $calendar,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly RecordScope $scope,
    ) {}

    /**
     * Work date for a punch: for a night shift, a punch before the previous
     * day's shift end belongs to that previous work date.
     */
    public function workDateFor(Employee $employee, Carbon $at): Carbon
    {
        $tz = $this->calendar->timezone($employee);
        $local = $at->copy()->setTimezone($tz);
        $yesterday = $local->copy()->subDay()->startOfDay();
        $prevShift = $this->calendar->shiftFor($employee, $yesterday);
        if ($prevShift && ($prevShift->crosses_midnight || $prevShift->end_time <= $prevShift->start_time)) {
            [, $end] = $prevShift->window($yesterday, $tz);
            // Allow punching out up to 4 hours after a night shift ends.
            if ($local->lessThan($end->copy()->addHours(4))) {
                return $yesterday;
            }
        }

        return $local->copy()->startOfDay();
    }

    /** Toggle: check in if not yet in today, otherwise check out. */
    /**
     * @param  array{lat?:?float, lng?:?float, accuracy?:?float, qr_site?:?int, qr_code?:?string}  $ctx  location / QR evidence checked by AttendancePolicy
     */
    public function punch(Employee $employee, ?string $ip = null, ?Carbon $at = null, array $ctx = []): AttendanceRecord
    {
        $at = ($at ?? now())->copy()->setTimezone(config('app.timezone'));
        $date = $this->workDateFor($employee, $at);
        $allowed = app(AttendancePolicy::class)->authorize($employee, $ctx + ['ip' => $ip]);

        return DB::transaction(function () use ($employee, $ip, $at, $date, $allowed) {
            $record = AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $date->toDateString())->lockForUpdate()->first();
            if ($record === null) {
                $record = new AttendanceRecord(['employee_id' => $employee->id, 'work_date' => $date->toDateString(), 'source' => 'web']);
                $record->check_in_at = $at;
                $record->check_in_ip = $ip;
                $record->check_in_method = $allowed['method'];
                $record->check_in_lat = $allowed['lat'];
                $record->check_in_lng = $allowed['lng'];
                $record->attendance_site_id = $allowed['site_id'];
            } elseif ($record->check_out_at === null && $record->check_in_at !== null) {
                if ($at->lessThan($record->check_in_at->copy()->addMinute())) {
                    throw ValidationException::withMessages(['action' => __('attendance.errors.too_soon')]);
                }
                $record->check_out_at = $at;
                $record->check_out_ip = $ip;
                $record->check_out_method = $allowed['method'];
                $record->check_out_lat = $allowed['lat'];
                $record->check_out_lng = $allowed['lng'];
                $record->attendance_site_id ??= $allowed['site_id'];
            } else {
                throw ValidationException::withMessages(['action' => __('attendance.errors.already_closed')]);
            }
            $this->compute($record, $employee);
            $record->save();

            return $record;
        });
    }

    /** Recompute worked/late/early/overtime minutes and status from punches + shift. */
    public function compute(AttendanceRecord $record, Employee $employee): void
    {
        $date = Carbon::parse($record->work_date->toDateString());
        $shift = $this->calendar->shiftFor($employee, $date);
        $record->shift_id = $shift?->id;
        $tz = $this->calendar->timezone($employee);
        $fullDay = $shift?->full_day_minutes ?? (int) ($this->rules()['full_day_hours'] * 60);
        $halfDay = $shift?->half_day_minutes ?? (int) ($this->rules()['half_day_hours'] * 60);

        $record->late_minutes = 0;
        $record->early_exit_minutes = 0;
        $record->overtime_minutes = 0;
        $record->worked_minutes = 0;

        if ($record->check_in_at && $shift && ! $shift->flexible) {
            [$start, $end] = $shift->window($date, $tz);
            $late = (int) floor(($record->check_in_at->getTimestamp() - $start->getTimestamp()) / 60);
            $record->late_minutes = $late > $shift->grace_minutes ? $late : 0;
            if ($record->check_out_at) {
                $early = (int) floor(($end->getTimestamp() - $record->check_out_at->getTimestamp()) / 60);
                $record->early_exit_minutes = max(0, $early);
            }
        }

        if ($record->check_in_at && $record->check_out_at) {
            $minutes = (int) floor(($record->check_out_at->getTimestamp() - $record->check_in_at->getTimestamp()) / 60) - ($shift?->break_minutes ?? 0);
            $record->worked_minutes = max(0, min($minutes, 24 * 60));
            if ($shift?->overtime_enabled && $record->worked_minutes > $fullDay) {
                $record->overtime_minutes = app(AttendancePolicy::class)->overtime($record->worked_minutes - $fullDay);
            }
            $record->status = match (true) {
                $record->worked_minutes >= $fullDay => 'present',
                $record->worked_minutes >= $halfDay => 'half_day',
                default => 'absent',
            };
        } elseif ($record->check_in_at) {
            $record->status = 'incomplete';
        }
    }

    /** HR entry / correction for any date (attendance.manage). */
    public function manual(Employee $employee, string $date, ?string $in, ?string $out, ?string $status, ?string $notes, string $source = 'manual'): AttendanceRecord
    {
        $tz = $this->calendar->timezone($employee);
        $record = AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first()
            ?? new AttendanceRecord(['employee_id' => $employee->id, 'work_date' => $date]);
        $old = $record->exists ? $record->only(['check_in_at', 'check_out_at', 'status']) : null;
        $appTz = config('app.timezone');
        $inAt = $in ? Carbon::parse($date.' '.$in, $tz)->setTimezone($appTz) : null;
        $outAt = $out ? Carbon::parse($date.' '.$out, $tz)->setTimezone($appTz) : null;
        if ($inAt && $outAt && $outAt->lessThanOrEqualTo($inAt)) {
            $outAt->addDay(); // night shift ending after midnight
        }
        $record->check_in_at = $inAt;
        $record->check_out_at = $outAt;
        $record->source = $source;
        $record->notes = $notes;
        $this->compute($record, $employee);
        if ($status !== null && $status !== '' && ! ($record->check_in_at && $record->check_out_at)) {
            $record->status = $status;
        }
        $record->save();
        $this->audit->log('attendance.'.$source, $record, old: $old, new: $record->only(['work_date', 'check_in_at', 'check_out_at', 'status']));

        return $record;
    }

    public function requestRegularization(Employee $employee, array $data): AttendanceRegularization
    {
        $date = Carbon::parse($data['work_date']);
        if ($date->greaterThan($this->calendar->today($employee))) {
            throw ValidationException::withMessages(['work_date' => __('attendance.errors.future')]);
        }
        if (AttendanceRegularization::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['work_date' => __('attendance.errors.pending_exists')]);
        }
        $reg = AttendanceRegularization::create(['employee_id' => $employee->id] + $data);
        $this->notifyApprover($employee, new RequestSubmittedNotification('regularization', $employee->display_name, $date->toDateString(), route('tenant.attendance.approvals', ['tenant' => $this->context->get()->slug])));

        return $reg;
    }

    public function decideRegularization(AttendanceRegularization $reg, User $user, bool $approve, ?string $note): void
    {
        $this->assertCanDecide($reg->employee, $user, 'attendance.approve');
        if ($reg->status !== 'pending') {
            throw ValidationException::withMessages(['action' => __('attendance.errors.already_decided')]);
        }
        DB::transaction(function () use ($reg, $user, $approve, $note) {
            $reg->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            if ($approve) {
                $this->manual($reg->employee, $reg->work_date->toDateString(), substr($reg->check_in, 0, 5), substr($reg->check_out, 0, 5), null, $reg->reason, 'regularized');
            }
        });
        $reg->employee->user?->notify(new RequestDecidedNotification('regularization', $approve, $reg->work_date->toDateString(), $note, route('tenant.attendance.my', ['tenant' => $this->context->get()->slug])));
    }

    /**
     * Close a day for a tenant: every current employee without a record gets
     * holiday / weekly_off / on_leave / absent. Existing punches without a
     * check-out stay "incomplete" for regularisation. Idempotent.
     */
    public function closeDay(Tenant $tenant, Carbon $date): int
    {
        return $this->context->runAs($tenant, function () use ($date) {
            $this->calendar->flush();
            $count = 0;
            $joinedBy = $date->toDateString();
            $employees = Employee::query()->current()->whereDate('date_of_joining', '<=', $joinedBy)->with('branch')->get();
            $existing = AttendanceRecord::query()->whereDate('work_date', $joinedBy)->pluck('employee_id')->flip();
            $onLeave = LeaveRequest::query()->where('status', LeaveRequest::APPROVED)
                ->whereDate('start_date', '<=', $joinedBy)->whereDate('end_date', '>=', $joinedBy)->pluck('employee_id')->flip();

            foreach ($employees as $e) {
                if ($existing->has($e->id)) {
                    continue;
                }
                $status = match (true) {
                    $onLeave->has($e->id) => 'on_leave',
                    $this->calendar->holidayOn($e, $date) !== null => 'holiday',
                    $this->calendar->isWeeklyOff($e, $date) => 'weekly_off',
                    default => 'absent',
                };
                AttendanceRecord::create(['employee_id' => $e->id, 'work_date' => $joinedBy, 'status' => $status, 'source' => 'system', 'shift_id' => $this->calendar->shiftFor($e, $date)?->id]);
                $count++;
            }

            return $count;
        });
    }

    /** @return array{grace_minutes:int,full_day_hours:float,half_day_hours:float,auto_mark_absent:bool} */
    public function rules(): array
    {
        $stored = (array) (\App\Models\TenantSetting::query()->where('group', 'attendance')->where('key', 'rules')->value('value') ?? []);

        return array_merge(['grace_minutes' => 0, 'full_day_hours' => 8, 'half_day_hours' => 4, 'auto_mark_absent' => true], array_intersect_key($stored, array_flip(['grace_minutes', 'full_day_hours', 'half_day_hours', 'auto_mark_absent', 'overtime_enabled', 'methods', 'flexible_hours', 'geofence_recommended'])));
    }

    public function assertCanDecide(Employee $employee, User $user, string $permission): void
    {
        if ($employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('attendance.errors.own_request')]);
        }
        if (! $this->scope->canSeeEmployee($user, $permission, $employee)) {
            abort(403);
        }
    }

    private function notifyApprover(Employee $employee, $notification): void
    {
        $employee->loadMissing('manager.user');
        $employee->manager?->user?->notify($notification);
    }
}
