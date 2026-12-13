<?php

namespace Tests\Feature\Time;

use App\Models\AttendanceRecord;
use App\Models\Holiday;
use App\Models\HolidayCalendar;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Time\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-05-04 10:00:00')); // a Monday
    }

    private function setupTenant(): array
    {
        $result = $this->provision(['slug' => 'acme', 'financial_year_start_month' => 1, 'timezone' => 'UTC', 'hr_policy' => ['template_key' => 'information_technology']]);
        $tenant = $result->tenant;
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id, 'date_of_joining' => '2025-01-01'], $empUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp];
    }

    public function test_policy_template_creates_leave_types_and_default_shift(): void
    {
        [, $tenant] = $this->setupTenant();
        $this->asTenant($tenant, function () {
            $this->assertSame('12.0', (string) LeaveType::where('key', 'casual')->value('annual_quota'));
            $this->assertNull(LeaveType::where('key', 'unpaid')->value('annual_quota'));
            $this->assertTrue(LeaveType::where('key', 'earned')->value('carry_forward'));
            $this->assertTrue(Shift::where('is_default', true)->exists());
            $this->assertTrue(HolidayCalendar::where('is_default', true)->exists());
        });
    }

    public function test_apply_counts_working_days_and_approval_deducts_balance(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp] = $this->setupTenant();
        $casual = $this->asTenant($tenant, fn () => LeaveType::where('key', 'casual')->first());
        $this->asTenant($tenant, function () {
            $cal = HolidayCalendar::where('is_default', true)->first();
            Holiday::create(['holiday_calendar_id' => $cal->id, 'date' => '2026-05-13', 'name' => 'Founders Day']);
            Holiday::create(['holiday_calendar_id' => $cal->id, 'date' => '2026-05-14', 'name' => 'Optional', 'is_optional' => true]);
        });

        // Mon 11 → Mon 18 May: weekend 16–17 and holiday 13th excluded, optional holiday counts → 5 days; end half → 4.5
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/leave/my')->assertOk()->assertSee('Casual Leave');
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $casual->id, 'start_date' => '2026-05-11', 'end_date' => '2026-05-18', 'end_half' => '1', 'reason' => 'Trip'])
            ->assertSessionHasNoErrors();
        $req = $this->asTenant($tenant, fn () => LeaveRequest::firstOrFail());
        $this->assertSame('4.5', (string) $req->days);
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);

        $svc = app(LeaveService::class);
        $this->assertSame('7.5', $this->asTenant($tenant, fn () => $svc->available($emp->fresh(), $casual, 2026)), 'Pending counts against availability');

        // Overlap rejected
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $casual->id, 'start_date' => '2026-05-12', 'end_date' => '2026-05-12'])->assertSessionHasErrors('start_date');

        // The employee cannot approve; the manager can.
        $this->post("/t/acme/leave/requests/{$req->public_id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/leave/approvals')->assertOk()->assertSee('Eli Test');
        $this->post("/t/acme/leave/requests/{$req->public_id}/decision", ['decision' => 'approve', 'note' => 'Enjoy'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $req->fresh()->status);
        Notification::assertSentTo($empUser, RequestDecidedNotification::class, fn ($n) => $n->approved);
        $this->asTenant($tenant, function () use ($svc, $emp, $casual) {
            $b = $svc->balance($emp->fresh(), $casual, 2026);
            $this->assertSame('4.5', (string) $b->used);
            $this->assertSame('7.5', $svc->available($emp->fresh(), $casual, 2026));
        });
        $this->post("/t/acme/leave/requests/{$req->public_id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('action');
    }

    public function test_insufficient_balance_half_day_rules_and_year_boundary(): void
    {
        [, $tenant, , , $empUser] = $this->setupTenant();
        $bereavement = $this->asTenant($tenant, fn () => LeaveType::where('key', 'bereavement')->first());
        $this->asTenant($tenant, fn () => $bereavement->update(['allow_half_day' => false]));
        $this->actingAsMember($empUser, $tenant);

        $this->post('/t/acme/leave/requests', ['leave_type_id' => $bereavement->id, 'start_date' => '2026-05-11', 'end_date' => '2026-05-15'])->assertSessionHasErrors('leave_type_id');
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $bereavement->id, 'start_date' => '2026-05-11', 'end_date' => '2026-05-11', 'start_half' => '1'])->assertSessionHasErrors('start_half');
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $bereavement->id, 'start_date' => '2026-12-31', 'end_date' => '2027-01-01'])->assertSessionHasErrors('end_date');
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $bereavement->id, 'start_date' => '2026-05-16', 'end_date' => '2026-05-17'])->assertSessionHasErrors('end_date'); // weekend only
        $unpaid = $this->asTenant($tenant, fn () => LeaveType::where('key', 'unpaid')->first());
        $this->post('/t/acme/leave/requests', ['leave_type_id' => $unpaid->id, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30'])->assertSessionHasNoErrors();
    }

    public function test_proration_monthly_accrual_and_carry_forward(): void
    {
        [, $tenant] = $this->setupTenant();
        $this->asTenant($tenant, function () {
            $svc = app(LeaveService::class);
            $type = LeaveType::create(['key' => 'annual', 'name' => 'Annual', 'annual_quota' => '24', 'carry_forward' => true, 'max_carry_forward' => '5']);
            $joiner = app(\App\Services\Hr\EmployeeService::class)->create(['first_name' => 'New', 'date_of_joining' => '2026-07-15', 'employment_type' => 'full_time', 'status' => 'active']);
            $this->assertSame('12.0', (string) $svc->balance($joiner, $type, 2026)->entitled, 'Joined in July: 6 of 12 months');

            $veteran = app(\App\Services\Hr\EmployeeService::class)->create(['first_name' => 'Old', 'date_of_joining' => '2020-01-01', 'employment_type' => 'full_time', 'status' => 'active']);
            $b2025 = $svc->balance($veteran, $type, 2025);
            $b2025->forceFill(['used' => '10'])->save();
            $this->assertSame('5.0', (string) $svc->balance($veteran, $type, 2026)->carried_forward, '14 left, capped at 5');

            $monthly = LeaveType::create(['key' => 'sick_m', 'name' => 'Sick (monthly)', 'annual_quota' => '12', 'accrual' => 'monthly']);
            $this->assertSame('5.0', $svc->available($veteran, $monthly, 2026, Carbon::parse('2026-05-04')), 'Jan–May accrued');
        });
    }

    public function test_hr_cancels_approved_leave_and_balance_is_restored(): void
    {
        [$result, $tenant, $mgrUser, , $empUser, $emp] = $this->setupTenant();
        $owner = $this->owner($result);
        $casual = $this->asTenant($tenant, fn () => LeaveType::where('key', 'casual')->first());
        $req = $this->asTenant($tenant, fn () => app(LeaveService::class)->apply($emp, ['leave_type_id' => $casual->id, 'start_date' => '2026-05-05', 'end_date' => '2026-05-06']));
        $this->asTenant($tenant, fn () => app(LeaveService::class)->approve($req, $mgrUser));

        $this->actingAsMember($empUser, $tenant)->post("/t/acme/leave/requests/{$req->public_id}/cancel")->assertSessionHasErrors('action');
        $this->actingAsMember($owner, $tenant)->post("/t/acme/leave/requests/{$req->public_id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->assertSame('0.0', $this->asTenant($tenant, fn () => (string) app(LeaveService::class)->balance($emp, $casual, 2026)->used));
    }

    public function test_manager_scope_and_adjustments(): void
    {
        [$result, $tenant, $mgrUser] = $this->setupTenant();
        $owner = $this->owner($result);
        $stranger = $this->employee($tenant, ['first_name' => 'Zed']);
        $casual = $this->asTenant($tenant, fn () => LeaveType::where('key', 'casual')->first());
        $req = $this->asTenant($tenant, fn () => app(LeaveService::class)->apply($stranger, ['leave_type_id' => $casual->id, 'start_date' => '2026-05-05', 'end_date' => '2026-05-05']));

        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/leave/requests/{$req->public_id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->get('/t/acme/leave/approvals')->assertDontSee('Zed Test');

        $this->actingAsMember($owner, $tenant)->get('/t/acme/leave/types')->assertOk();
        $this->get('/t/acme/leave/balances')->assertOk()->assertSee('Zed Test');
        $this->get('/t/acme/leave/requests')->assertOk()->assertSee('Zed Test');
        $this->post('/t/acme/leave/balances/adjust', ['employee_id' => $stranger->id, 'leave_type_id' => $casual->id, 'year' => 2026, 'delta' => '2.5', 'reason' => 'Comp off'])->assertSessionHasNoErrors();
        $this->post('/t/acme/leave/balances/adjust', ['employee_id' => $stranger->id, 'leave_type_id' => $casual->id, 'year' => 2026, 'delta' => '0.3', 'reason' => 'x'])->assertSessionHasErrors('delta');
        $this->assertSame('13.5', $this->asTenant($tenant, fn () => app(LeaveService::class)->available($stranger, $casual, 2026)));

        $this->post('/t/acme/leave/types', ['name' => 'Study Leave', 'annual_quota' => '5', 'accrual' => 'yearly', 'is_paid' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($this->asTenant($tenant, fn () => LeaveType::where('key', 'study_leave')->exists()));
    }

    public function test_approval_marks_closed_days_as_on_leave(): void
    {
        [, $tenant, $mgrUser, , , $emp] = $this->setupTenant();
        $casual = $this->asTenant($tenant, fn () => LeaveType::where('key', 'casual')->first());
        $this->asTenant($tenant, fn () => AttendanceRecord::create(['employee_id' => $emp->id, 'work_date' => '2026-05-04', 'status' => 'absent', 'source' => 'system']));
        $req = $this->asTenant($tenant, fn () => app(LeaveService::class)->apply($emp, ['leave_type_id' => $casual->id, 'start_date' => '2026-05-04', 'end_date' => '2026-05-04'], true));
        $this->asTenant($tenant, fn () => app(LeaveService::class)->approve($req, $mgrUser));
        $this->assertSame('on_leave', $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->value('status')));
    }
}
