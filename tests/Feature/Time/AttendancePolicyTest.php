<?php

namespace Tests\Feature\Time;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSite;
use App\Models\HolidayCalendar;
use App\Models\Shift;
use App\Services\Time\AttendancePolicy;
use App\Support\Spreadsheet\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class AttendancePolicyTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme', 'timezone' => 'Asia/Kolkata']);
        $tenant = $result->tenant;
        app(\App\Services\Modules\ModuleManager::class)->enable($tenant, ['attendance', 'shifts', 'holidays']);
        $this->asTenant($tenant, function () {
            Shift::query()->update(['is_default' => false]);
            HolidayCalendar::query()->update(['is_default' => false]);
            Shift::create(['name' => 'General', 'code' => 'GEN', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'grace_minutes' => 10,
                'full_day_minutes' => 480, 'half_day_minutes' => 240, 'weekly_off' => [6, 7], 'is_default' => true, 'overtime_enabled' => true]);
        });
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli'], $empUser);
        $this->asTenant($tenant, fn () => $emp->forceFill(['employee_code' => 'E-1'])->save());

        return [$result, $tenant, $empUser, $emp, $this->owner($result)];
    }

    public function test_site_mode_allows_office_ip_or_geofence_and_rejects_elsewhere(): void
    {
        [, $tenant, $empUser, , $owner] = $this->setupTenant();
        $this->travelTo(Carbon::parse('2026-05-04 09:00:00', 'Asia/Kolkata'));
        $this->actingAsMember($owner, $tenant)->put('/t/acme/attendance/policy', ['mode' => 'site', 'ot_min_minutes' => 0, 'ot_round_minutes' => 0, 'ot_round_mode' => 'down'])
            ->assertSessionHasErrors('mode');
        $this->post('/t/acme/attendance/sites', ['name' => 'HQ', 'latitude' => '12.9716', 'longitude' => '77.5946', 'radius_m' => 150, 'ip_ranges' => "203.0.113.0/24\nnot-an-ip"])->assertSessionHasErrors('ip_ranges');
        $this->post('/t/acme/attendance/sites', ['name' => 'HQ', 'latitude' => '12.9716', 'longitude' => '77.5946', 'radius_m' => 150, 'ip_ranges' => '203.0.113.0/24', 'qr_enabled' => '1'])->assertSessionHasNoErrors();
        $this->put('/t/acme/attendance/policy', ['mode' => 'site', 'ot_min_minutes' => 30, 'ot_round_minutes' => 15, 'ot_round_mode' => 'down'])->assertSessionHasNoErrors();

        // Outside: no office IP and far away.
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/attendance/punch', ['lat' => 28.61, 'lng' => 77.20, 'accuracy' => 20])->assertSessionHasErrors('action');
        // Imprecise location is refused with its own message.
        $this->post('/t/acme/attendance/punch', ['lat' => 12.9716, 'lng' => 77.5946, 'accuracy' => 900])->assertSessionHasErrors('action');
        // Inside the geofence.
        $this->post('/t/acme/attendance/punch', ['lat' => 12.9720, 'lng' => 77.5950, 'accuracy' => 15])->assertSessionHas('status', __('attendance.checked_in'));
        $rec = $this->asTenant($tenant, fn () => AttendanceRecord::firstOrFail());
        $this->assertSame('geo', $rec->check_in_method);
        $this->assertNotNull($rec->attendance_site_id);

        // Office network check-out (19:20 → 10h20 − 1h break = 560 min; 80 OT → rounded down to 75).
        $this->travelTo(Carbon::parse('2026-05-04 19:20:00', 'Asia/Kolkata'));
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/t/acme/attendance/punch')->assertSessionHas('status', __('attendance.checked_out'));
        $rec->refresh();
        $this->assertSame('ip', $rec->check_out_method);
        $this->assertSame(75, $rec->overtime_minutes);
    }

    public function test_qr_kiosk_and_qr_only_mode(): void
    {
        [, $tenant, $empUser, , $owner] = $this->setupTenant();
        $site = $this->asTenant($tenant, fn () => AttendanceSite::create(['name' => 'Gate', 'qr_secret' => str_repeat('s', 40), 'qr_enabled' => true]));
        $this->actingAsMember($owner, $tenant)->put('/t/acme/attendance/policy', ['mode' => 'qr', 'ot_min_minutes' => 0, 'ot_round_minutes' => 0, 'ot_round_mode' => 'down'])->assertSessionHasNoErrors();
        $this->get('/t/acme/attendance/kiosk/'.$site->id)->assertOk()->assertSee('<svg', false);

        $this->actingAsMember($empUser, $tenant)->post('/t/acme/attendance/punch')->assertSessionHasErrors('action');
        $this->get('/t/acme/attendance/kiosk/'.$site->id)->assertForbidden();
        $code = $this->asTenant($tenant, fn () => app(AttendancePolicy::class)->qrCode($site));
        $this->get('/t/acme/attendance/qr?site='.$site->id.'&code='.$code)->assertOk()->assertSee('Gate');
        $this->post('/t/acme/attendance/qr', ['site' => $site->id, 'code' => 'wrong'])->assertSessionHasErrors('action');
        $this->post('/t/acme/attendance/qr', ['site' => $site->id, 'code' => $code])->assertRedirect('/t/acme/attendance/my');
        $this->assertSame('qr', $this->asTenant($tenant, fn () => AttendanceRecord::firstOrFail()->check_in_method));

        // Codes expire after two windows.
        $this->travel(2)->minutes();
        $this->post('/t/acme/attendance/qr', ['site' => $site->id, 'code' => $code])->assertSessionHasErrors('action');
    }

    public function test_overtime_rounding_modes(): void
    {
        [, $tenant] = $this->setupTenant();
        $this->asTenant($tenant, function () {
            $p = app(AttendancePolicy::class);
            $p->save(['ot_min_minutes' => 30, 'ot_round_minutes' => 15, 'ot_round_mode' => 'nearest']);
            $this->assertSame(0, $p->overtime(25));
            $this->assertSame(45, $p->overtime(38));
            $p->save(['ot_round_mode' => 'up']);
            $this->assertSame(45, $p->overtime(31));
            $p->save(['ot_round_minutes' => 0]);
            $this->assertSame(31, $p->overtime(31));
        });
    }

    public function test_biometric_import_csv_and_xlsx_respects_hr_corrections(): void
    {
        [, $tenant, , $emp, $owner] = $this->setupTenant();
        $other = $this->employee($tenant, ['first_name' => 'Ola']);
        $this->asTenant($tenant, fn () => $other->forceFill(['employee_code' => 'E-2'])->save());
        $this->asTenant($tenant, fn () => AttendanceRecord::create(['employee_id' => $other->id, 'work_date' => '2026-05-04', 'status' => 'present', 'source' => 'manual']));
        $this->travelTo(Carbon::parse('2026-05-06 12:00:00', 'Asia/Kolkata'));

        $csv = "employee_code,punch_time,direction\nE-1,2026-05-04 09:05,in\nE-1,2026-05-04 13:00,\nE-1,2026-05-04 18:30,out\nE-2,2026-05-04 09:00,in\nZZ,2026-05-04 09:00,in\nE-1,bad,in\n";
        $this->actingAsMember($owner, $tenant)->post('/t/acme/attendance/import', ['file' => UploadedFile::fake()->createWithContent('punches.csv', $csv)])
            ->assertSessionHas('status', __('attendance.import.done', ['records' => 1, 'skipped' => 1, 'errors' => 2]));
        $rec = $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->firstOrFail());
        $this->assertSame('biometric', $rec->source);
        $this->assertSame('09:05', $rec->check_in_at->setTimezone('Asia/Kolkata')->format('H:i'));
        $this->assertSame('18:30', $rec->check_out_at->setTimezone('Asia/Kolkata')->format('H:i'));
        $this->assertSame('present', $rec->status);
        $this->assertSame('manual', $this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $other->id)->value('source')));

        $xlsx = Xlsx::write([['employee_code', 'punch_time'], ['E-1', '2026-05-05 09:00'], ['E-1', '2026-05-05 17:00']]);
        $this->post('/t/acme/attendance/import', ['file' => UploadedFile::fake()->createWithContent('punches.xlsx', $xlsx)])->assertSessionHasNoErrors();
        $this->assertTrue($this->asTenant($tenant, fn () => AttendanceRecord::where('employee_id', $emp->id)->whereDate('work_date', '2026-05-05')->exists()));
        $this->get('/t/acme/attendance/policy')->assertOk()->assertSee('punches.xlsx');
    }
}
