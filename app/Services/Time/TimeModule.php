<?php

namespace App\Services\Time;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRegularization;
use App\Models\HolidayCalendar;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Services\Access\RecordScope;
use App\Services\Hr\HrPolicyApplier;
use App\Services\Modules\ModuleManager;
use App\Support\Dashboard\Widgets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Registers the time modules' HR-policy handlers and dashboard widgets. */
final class TimeModule
{
    public static function register(): void
    {
        HrPolicyApplier::register('leave_categories', function (array $categories) {
            $n = 0;
            foreach ($categories as $c) {
                $key = Str::snake((string) ($c['key'] ?? $c['name'] ?? ''));
                if ($key === '' || LeaveType::query()->where('key', $key)->exists()) {
                    continue;
                }
                LeaveType::create([
                    'key' => Str::limit($key, 40, ''),
                    'name' => (string) ($c['name'] ?? Str::headline($key)),
                    'is_paid' => (bool) ($c['paid'] ?? true),
                    'annual_quota' => isset($c['days_per_year']) ? (string) $c['days_per_year'] : null,
                    'carry_forward' => (bool) ($c['carry_forward'] ?? false),
                    'accrual' => ($c['accrual'] ?? 'yearly') === 'monthly' ? 'monthly' : 'yearly',
                    'gender' => in_array($c['gender'] ?? null, ['female', 'male'], true) ? $c['gender'] : null,
                ]);
                $n++;
            }

            return $n;
        });

        HrPolicyApplier::register('shift_structures', function (array $shifts) {
            $n = 0;
            $hasDefault = Shift::query()->where('is_default', true)->exists();
            foreach ($shifts as $i => $s) {
                $name = (string) ($s['name'] ?? 'Shift '.($i + 1));
                if (Shift::query()->where('name', $name)->exists()) {
                    continue;
                }
                $code = Str::upper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)) ?: 'S', 10, ''));
                for ($k = 2; Shift::query()->where('code', $code)->exists(); $k++) {
                    $code .= $k;
                }
                $breaks = collect($s['breaks'] ?? [])->sum(fn ($b) => (int) ($b['minutes'] ?? 0));
                Shift::create([
                    'name' => $name, 'code' => $code,
                    'start_time' => $s['start'] ?? '09:00', 'end_time' => $s['end'] ?? '18:00',
                    'crosses_midnight' => (bool) ($s['crosses_midnight'] ?? false),
                    'flexible' => (bool) ($s['flexible'] ?? false),
                    'core_start' => $s['core_hours'][0] ?? null, 'core_end' => $s['core_hours'][1] ?? null,
                    'break_minutes' => $breaks,
                    'weekly_off' => [6, 7],
                    'is_default' => ! $hasDefault && $i === 0,
                ]);
                $n++;
            }

            return $n;
        });

        HrPolicyApplier::register('attendance_rules', function (array $rules, Tenant $tenant) {
            $row = TenantSetting::query()->firstOrNew(['group' => 'attendance', 'key' => 'rules']);
            $row->tenant_id = $tenant->id;
            $row->value = $rules + ['auto_mark_absent' => true];
            $row->save();
            if (! HolidayCalendar::query()->exists()) {
                HolidayCalendar::create(['name' => __('holidays.default_calendar', ['country' => $tenant->country_code ?: '—']), 'country_code' => $tenant->country_code, 'is_default' => true]);
            }

            return 1;
        });

        Widgets::register('my_day', function (Request $request) {
            $modules = app(ModuleManager::class);
            $me = app(RecordScope::class)->employeeFor($request->user());
            if ($me === null || ! $modules->isUsable('attendance') && ! $modules->isUsable('leave')) {
                return null;
            }
            $calendar = app(WorkCalendar::class);
            $today = $calendar->today($me);
            $data = ['employee' => $me, 'attendance' => null, 'shift' => null, 'balances' => collect(), 'canPunch' => false];
            if ($modules->isUsable('attendance') && Gate::allows('attendance.punch')) {
                $data['canPunch'] = true;
                $date = app(AttendanceService::class)->workDateFor($me, now());
                $data['attendance'] = AttendanceRecord::query()->where('employee_id', $me->id)->whereDate('work_date', $date)->first();
                $data['shift'] = $calendar->shiftFor($me, $date);
                $data['holiday'] = $calendar->holidayOn($me, $today);
            }
            if ($modules->isUsable('leave') && Gate::allows('leave.view')) {
                $svc = app(LeaveService::class);
                $year = $svc->yearOf($today);
                $data['balances'] = LeaveType::query()->where('is_active', true)->whereNotNull('annual_quota')
                    ->where(fn ($q) => $q->whereNull('gender')->orWhere('gender', $me->gender))->orderBy('name')->limit(4)->get()
                    ->map(fn ($t) => ['type' => $t, 'available' => $svc->available($me, $t, $year)]);
            }

            return ['view' => 'tenant.widgets.my-day', 'data' => $data];
        }, 5);

        Widgets::register('approvals', function (Request $request) {
            $user = $request->user();
            $scope = app(RecordScope::class);
            $modules = app(ModuleManager::class);
            $counts = [];
            if ($modules->isUsable('leave') && Gate::allows('leave.approve')) {
                $ids = $scope->visibleEmployeeIds($user, 'leave.approve');
                $counts['leave'] = LeaveRequest::query()->where('status', 'pending')
                    ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
                    ->whereHas('employee', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id)))->count();
            }
            if ($modules->isUsable('attendance') && Gate::allows('attendance.approve')) {
                $ids = $scope->visibleEmployeeIds($user, 'attendance.approve');
                $counts['regularization'] = AttendanceRegularization::query()->where('status', 'pending')
                    ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
                    ->whereHas('employee', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $user->id)))->count();
            }
            if ($counts === []) {
                return null;
            }
            $onLeaveToday = [];
            if ($modules->isUsable('leave') && Gate::allows('leave.view')) {
                $ids = $scope->visibleEmployeeIds($user, 'leave.view');
                $onLeaveToday = LeaveRequest::query()->with('employee:id,public_id,first_name,last_name,display_name,photo_path', 'leaveType:id,name,color')
                    ->where('status', 'approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())
                    ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))->limit(8)->get();
            }

            return ['view' => 'tenant.widgets.approvals', 'data' => ['counts' => $counts, 'onLeaveToday' => $onLeaveToday]];
        }, 8);
    }
}
