<?php

namespace Tests\Feature\Time;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRegularization;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Services\Time\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function setupTenant(): array
    {
        $result = $this->provision(['slug' => 'acme', 'timezone' => 'Asia/Kolkata']);
        $tenant = $result->tenant;
        app(\App\Services\Modules\ModuleManager::class)->enable($tenant, ['attendance', 'shifts', 'holidays', 'leave']);
        $this->asTenant($tenant, function () {
            Shift::query()->update(['is_default' => false]);
            HolidayCalendar::query()->update(['is_default' => false]);
        });
        $this->asTenant($tenant, fn () => Shift::create(['name' => 'General', 'code' => 'GEN', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10, 'full_day_minutes' => 480, 'half_day_minutes' => 240, 'weekly_off' => [6, 7], 'is_default' => true, 'overtime_enabled' => true]));
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp];
    }

    public function test_punch_in_and_out_computes_late_worked_overtime_and_status(): void
    {
        [, $tenant, , , $empUser, $emp] = $this->setupTenant();
        // 09:25 IST check-in (25 min late, grace 10) → 19:10 IST check-out
        $this->travelTo(Carbon::parse('2026-05-04 09:25:00', 'Asia/Kolkata'));
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/attendance/my')->assertOk()->assertSee(__('attendance.check_in'));
        $this->post('/t/acme/attendance/punch')->assertSessionHas('status', __('attendance.checked_in'));
        $this->post('/t/acme/attendance/punch')->assertSessionHasErrors('action'); // too soon

        $this->travelTo(Carbon::parse('2026-05-04 19:10:00', 'Asia/Kolkata'));
        $this->post('/t/acme/attendance/punch')->assertSessionHas('status', __('attendance.checked_out'));
        $r = $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->firstOrFail());
        $this->assertSame('2026-05-04', $r->work_date->toDateString());
        $this->assertSame(25, $r->late_minutes);
        $this->assertSame(525, $r->worked_minutes); // 585 − 60 break
        $this->assertSame(45, $r->overtime_minutes);
        $this->assertSame('present', $r->status);
        $this->post('/t/acme/attendance/punch')->assertSessionHasErrors('action');
    }

    public function test_night_shift_punch_out_after_midnight_belongs_to_previous_day(): void
    {
        [, $tenant, , , , $emp] = $this->setupTenant();
        $this->asTenant($tenant, function () use ($emp) {
            $night = Shift::create(['name' => 'Night', 'code' => 'NGT', 'start_time' => '22:00', 'end_time' => '06:00', 'crosses_midnight' => true, 'full_day_minutes' => 420, 'half_day_minutes' => 210, 'weekly_off' => []]);
            ShiftAssignment::create(['employee_id' => $emp->id, 'shift_id' => $night->id, 'effective_from' => '2026-05-01']);
            $svc = app(AttendanceService::class);
            $svc->punch($emp, null, Carbon::parse('2026-05-04 21:55:00', 'Asia/Kolkata'));
            $r = $svc->punch($emp, null, Carbon::parse('2026-05-05 06:05:00', 'Asia/Kolkata'));
            $this->assertSame('2026-05-04', $r->work_date->toDateString());
            $this->assertSame(490, $r->worked_minutes);
            $this->assertSame('present', $r->status);
            $this->assertSame(0, $r->late_minutes);
        });
    }

    public function test_regularization_request_and_manager_approval_updates_record(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp] = $this->setupTenant();
        $this->travelTo(Carbon::parse('2026-05-06 12:00:00', 'Asia/Kolkata'));
        $this->actingAsMember($empUser, $tenant)
            ->post('/t/acme/attendance/regularizations', ['work_date' => '2026-05-05', 'check_in' => '09:00', 'check_out' => '18:00', 'reason' => 'Forgot to punch'])
            ->assertSessionHasNoErrors();
        $this->post('/t/acme/attendance/regularizations', ['work_date' => '2026-05-05', 'check_in' => '09:00', 'check_out' => '18:00', 'reason' => 'Again'])->assertSessionHasErrors('work_date');
        $reg = $this->asTenant($tenant, fn () => AttendanceRegularization::firstOrFail());
        $this->post("/t/acme/attendance/approvals/{$reg->id}", ['decision' => 'approve'])->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/attendance/approvals')->assertOk()->assertSee('Forgot to punch');
        $this->post("/t/acme/attendance/approvals/{$reg->id}", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $r = $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->whereDate('work_date', '2026-05-05')->firstOrFail());
        $this->assertSame('regularized', $r->source);
        $this->assertSame('present', $r->status);
        $this->assertSame(480, $r->worked_minutes);
    }

    public function test_day_close_marks_absent_holiday_weekly_off_and_leave_idempotently(): void
    {
        [, $tenant, , $mgr, , $emp] = $this->setupTenant();
        $other = $this->employee($tenant, ['first_name' => 'Ola']);
        $this->asTenant($tenant, function () use ($emp, $other) {
            $cal = HolidayCalendar::create(['name' => 'IN', 'is_default' => true]);
            Holiday::create(['holiday_calendar_id' => $cal->id, 'date' => '2026-05-01', 'name' => 'May Day']);
            $type = LeaveType::create(['key' => 'cl', 'name' => 'CL', 'annual_quota' => '10']);
            LeaveRequest::create(['employee_id' => $other->id, 'leave_type_id' => $type->id, 'start_date' => '2026-05-04', 'end_date' => '2026-05-04', 'days' => '1', 'balance_year' => 2026, 'status' => 'approved']);
        });
        $svc = app(AttendanceService::class);

        $svc->closeDay($tenant, Carbon::parse('2026-05-01'));
        $svc->closeDay($tenant, Carbon::parse('2026-05-02'));
        $created = $svc->closeDay($tenant, Carbon::parse('2026-05-04'));
        $this->assertSame(3, $created);
        $this->assertSame(0, $svc->closeDay($tenant, Carbon::parse('2026-05-04')), 'Idempotent');

        $this->asTenant($tenant, function () use ($emp, $other) {
            $status = fn ($e, $d) => AttendanceRecord::where('employee_id', $e->id)->whereDate('work_date', $d)->value('status');
            $this->assertSame('holiday', $status($emp, '2026-05-01'));
            $this->assertSame('weekly_off', $status($emp, '2026-05-02'));
            $this->assertSame('absent', $status($emp, '2026-05-04'));
            $this->assertSame('on_leave', $status($other, '2026-05-04'));
        });
        $this->artisan('hrms:attendance-close', ['--date' => '2026-05-05'])->assertSuccessful();
    }

    public function test_team_view_respects_scope_and_hr_can_correct(): void
    {
        [$result, $tenant, $mgrUser, , , $emp] = $this->setupTenant();
        $owner = $this->owner($result);
        $this->employee($tenant, ['first_name' => 'Stranger']);

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/attendance/team?date=2026-05-04')->assertOk()->assertSee('Eli Test')->assertDontSee('Stranger Test');
        $this->post("/t/acme/attendance/employees/{$emp->public_id}", ['date' => '2026-05-04', 'status' => 'absent'])->assertForbidden();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/attendance/team?date=2026-05-04')->assertOk()->assertSee('Stranger Test');
        $this->post("/t/acme/attendance/employees/{$emp->public_id}", ['date' => '2026-05-04', 'check_in' => '09:00', 'check_out' => '14:30'])->assertSessionHasNoErrors();
        $r = $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->firstOrFail());
        $this->assertSame('half_day', $r->status);
        $this->assertSame('manual', $r->source);

        $csv = $this->get('/t/acme/attendance/export?month=2026-05')->assertOk()->streamedContent();
        $this->assertStringContainsString('half_day', $csv);
    }

    public function test_user_without_employee_record_gets_404_on_self_service(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/attendance/my')->assertNotFound();
        $this->get('/t/acme/leave/my')->assertNotFound();
    }

    public function test_shifts_and_holidays_management(): void
    {
        [$result, $tenant, , , , $emp] = $this->setupTenant();
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $tenant);
        $this->get('/t/acme/shifts')->assertOk();
        $this->post('/t/acme/shifts', ['name' => 'Late', 'code' => 'late', 'start_time' => '14:00', 'end_time' => '23:00', 'full_day_minutes' => 480, 'half_day_minutes' => 240, 'weekly_off' => [7], 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post('/t/acme/shifts', ['name' => 'Bad', 'code' => 'B2', 'start_time' => '09:00', 'end_time' => '18:00', 'full_day_minutes' => 240, 'half_day_minutes' => 300])->assertSessionHasErrors('half_day_minutes');
        $late = $this->asTenant($tenant, fn () => Shift::where('code', 'LATE')->firstOrFail());

        $this->post('/t/acme/shifts/assign', ['shift_id' => $late->id, 'employee_ids' => [$emp->id], 'effective_from' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->post('/t/acme/shifts/assign', ['shift_id' => $late->id, 'employee_ids' => [$emp->id], 'effective_from' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->asTenant($tenant, function () use ($emp) {
            $rows = ShiftAssignment::where('employee_id', $emp->id)->orderBy('effective_from')->get();
            $this->assertCount(2, $rows);
            $this->assertSame('2026-06-30', $rows[0]->effective_to->toDateString());
        });
        $this->delete("/t/acme/shifts/{$late->id}")->assertSessionHasErrors('record');

        $this->get('/t/acme/holidays')->assertOk();
        $this->post('/t/acme/holidays/calendars', ['name' => 'Pune', 'is_default' => '1'])->assertSessionHasNoErrors();
        $cal = $this->asTenant($tenant, fn () => HolidayCalendar::where('name', 'Pune')->firstOrFail());
        $this->post("/t/acme/holidays/calendars/{$cal->id}/holidays", ['date' => '2026-08-15', 'name' => 'Independence Day'])->assertSessionHasNoErrors();
        $this->post("/t/acme/holidays/calendars/{$cal->id}/holidays", ['date' => '2026-08-15', 'name' => 'Dup'])->assertSessionHasErrors('date');
        $this->get("/t/acme/holidays?calendar={$cal->id}&year=2026")->assertOk()->assertSee('Independence Day');

        // Branch calendars apply to branch employees.
        $branch = $this->asTenant($tenant, fn () => Branch::create(['name' => 'Delhi', 'code' => 'DEL']));
        $this->post('/t/acme/holidays/calendars', ['name' => 'Delhi cal', 'branch_id' => $branch->id])->assertSessionHasNoErrors();
        $this->asTenant($tenant, function () use ($emp, $branch, $cal) {
            $emp->update(['branch_id' => $branch->id]);
            $this->assertNotSame($cal->id, app(\App\Services\Time\WorkCalendar::class)->calendarId($emp->fresh()));
        });
    }

    public function test_dashboard_widgets_render_for_employee_and_manager(): void
    {
        [, $tenant, $mgrUser, , $empUser] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/dashboard')->assertOk()->assertSee(__('dashboard.my_day.title'));
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/dashboard')->assertOk()->assertSee(__('dashboard.approvals.title'));
    }
}
