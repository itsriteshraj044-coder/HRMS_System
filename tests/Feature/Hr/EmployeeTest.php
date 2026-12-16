<?php

namespace Tests\Feature\Hr;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;
use App\Models\TenantMembership;
use App\Services\Hr\EmployeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_hr_creates_employee_with_generated_code_history_and_encrypted_bank_details(): void
    {
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $dept = $this->asTenant($result->tenant, fn () => Department::create(['name' => 'Ops', 'code' => 'OPS']));

        $this->actingAsMember($owner, $result->tenant)->get('/t/acme/employees/create')->assertOk();
        $this->post('/t/acme/employees', [
            'first_name' => 'Priya', 'last_name' => 'Sharma', 'work_email' => 'priya@acme.test', 'employment_type' => 'full_time',
            'status' => 'probation', 'date_of_joining' => '2026-01-05', 'department_id' => $dept->id,
            'bank_account_number' => '123456789012', 'national_id' => 'ABCDE1234F',
            'emergency_contacts' => [['name' => 'Ravi', 'relation' => 'Brother', 'phone' => '+91 99999 00000'], ['name' => '', 'phone' => '']],
            'photo' => UploadedFile::fake()->image('p.png', 200, 200),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $e = $this->asTenant($result->tenant, fn () => Employee::where('work_email', 'priya@acme.test')->firstOrFail());
        $this->assertSame('EMP-0001', $e->employee_code);
        $this->assertSame('Priya Sharma', $e->display_name);
        $this->assertSame('123456789012', $e->bank_account_number);
        $this->assertCount(1, $e->emergency_contacts);
        $this->assertNotNull($e->photo_path);
        $raw = DB::table('employees')->where('id', $e->id)->value('bank_account_number');
        $this->assertStringNotContainsString('123456789012', $raw, 'Stored encrypted');
        $this->assertSame('joined', $this->asTenant($result->tenant, fn () => EmployeeHistory::where('employee_id', $e->id)->value('event')));

        $this->get("/t/acme/employees/{$e->public_id}")->assertOk()->assertSee('•••• 9012')->assertDontSee('123456789012');
        $this->get("/t/acme/employees/{$e->public_id}/photo")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_job_changes_are_recorded_as_history_and_cycles_rejected(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $boss = $this->employee($result->tenant, ['first_name' => 'Boss']);
        $mid = $this->employee($result->tenant, ['first_name' => 'Mid', 'reporting_manager_id' => $boss->id]);
        $dept = $this->asTenant($result->tenant, fn () => Department::create(['name' => 'Sales', 'code' => 'SAL']));
        $form = fn (Employee $e, array $o = []) => array_merge([
            'first_name' => $e->first_name, 'last_name' => $e->last_name, 'employment_type' => $e->employment_type, 'date_of_joining' => $e->date_of_joining->toDateString(),
            'reporting_manager_id' => $e->reporting_manager_id,
        ], $o);

        $this->actingAsMember($owner, $result->tenant);
        $this->put("/t/acme/employees/{$mid->public_id}", $form($mid, ['department_id' => $dept->id, 'effective_date' => '2026-03-01', 'remarks' => 'Reorg']))->assertSessionHasNoErrors();
        $h = $this->asTenant($result->tenant, fn () => EmployeeHistory::where('employee_id', $mid->id)->where('event', 'transfer')->firstOrFail());
        $this->assertSame('2026-03-01', $h->effective_date->toDateString());
        $this->assertSame($dept->id, $h->new_values['department_id']);

        // Boss cannot report to Mid (Mid reports to Boss).
        $this->put("/t/acme/employees/{$boss->public_id}", $form($boss, ['reporting_manager_id' => $mid->id]))->assertSessionHasErrors('reporting_manager_id');
        $this->put("/t/acme/employees/{$boss->public_id}", $form($boss, ['reporting_manager_id' => $boss->id]))->assertSessionHasErrors('reporting_manager_id');
        $this->expectException(\LogicException::class);
        $this->asTenant($result->tenant, fn () => $h->update(['remarks' => 'tamper']));
    }

    public function test_data_scopes_own_team_department_branch_all(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        [$d1, $d2] = $this->asTenant($tenant, fn () => [Department::create(['name' => 'A', 'code' => 'A']), Department::create(['name' => 'B', 'code' => 'B'])]);

        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Manager', 'department_id' => $d1->id], $mgrUser);
        $report = $this->employee($tenant, ['first_name' => 'Direct', 'department_id' => $d2->id, 'reporting_manager_id' => $mgr->id]);
        $indirect = $this->employee($tenant, ['first_name' => 'Indirect', 'department_id' => $d2->id, 'reporting_manager_id' => $report->id]);
        $peer = $this->employee($tenant, ['first_name' => 'Peer', 'department_id' => $d1->id]);

        $empUser = $this->member($tenant, ['employee']);
        $self = $this->employee($tenant, ['first_name' => 'Selfie', 'department_id' => $d1->id], $empUser);

        $headUser = $this->member($tenant, ['department_head']);
        $this->employee($tenant, ['first_name' => 'Head', 'department_id' => $d1->id], $headUser);

        // team: self + direct + indirect, not peers
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/employees')->assertOk()
            ->assertSee('Direct Test')->assertSee('Indirect Test')->assertDontSee('Peer Test');
        $this->get("/t/acme/employees/{$peer->public_id}")->assertForbidden();
        $this->get("/t/acme/employees/{$indirect->public_id}")->assertOk();

        // own
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/employees')->assertOk()->assertSee('Selfie Test')->assertDontSee('Peer Test');
        $this->get("/t/acme/employees/{$peer->public_id}")->assertForbidden();
        $this->get('/t/acme/my-profile')->assertRedirect(route('tenant.employees.show', ['tenant' => 'acme', 'employee' => $self->public_id]));
        $this->get("/t/acme/employees/{$self->public_id}/edit")->assertForbidden();

        // department: everyone in department A, nobody in B
        $this->actingAsMember($headUser, $tenant)->get('/t/acme/employees')->assertOk()
            ->assertSee('Peer Test')->assertSee('Manager Test')->assertDontSee('Direct Test');
    }

    public function test_cross_tenant_employee_is_not_found(): void
    {
        $a = $this->provision(['slug' => 'acme']);
        $b = $this->provision(['slug' => 'globex']);
        $owner = $this->owner($a);
        $foreign = $this->employee($b->tenant, ['first_name' => 'Hidden']);

        $this->actingAsMember($owner, $a->tenant);
        $this->get("/t/acme/employees/{$foreign->public_id}")->assertNotFound();
        $this->put("/t/acme/employees/{$foreign->public_id}", ['first_name' => 'X'])->assertNotFound();
        $this->post('/t/acme/employees', ['first_name' => 'X', 'employment_type' => 'full_time', 'status' => 'active', 'date_of_joining' => '2026-01-01', 'reporting_manager_id' => $foreign->id])
            ->assertSessionHasErrors('reporting_manager_id');
    }

    public function test_employee_limit_is_enforced(): void
    {
        $tenant = $this->tenant(['limits' => ['max_employees' => 2]]);
        $this->employee($tenant);
        $this->employee($tenant);
        $this->expectException(ValidationException::class);
        $this->employee($tenant);
    }

    public function test_exit_suspends_portal_access_and_rehire_restores_record(): void
    {
        Notification::fake();
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $user = $this->member($result->tenant, ['employee']);
        $e = $this->employee($result->tenant, ['status' => 'probation'], $user);

        $this->actingAsMember($owner, $result->tenant);
        $this->post("/t/acme/employees/{$e->public_id}/lifecycle", ['action' => 'confirm', 'date' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->assertSame('active', $e->fresh()->status);
        $this->post("/t/acme/employees/{$e->public_id}/lifecycle", ['action' => 'notice', 'date' => '2026-07-01', 'exit_date' => '2026-07-31', 'reason' => 'Relocating'])->assertSessionHasNoErrors();
        $this->post("/t/acme/employees/{$e->public_id}/lifecycle", ['action' => 'exit', 'date' => '2026-07-31', 'exit_status' => 'resigned'])->assertSessionHasNoErrors();
        $this->assertSame('resigned', $e->fresh()->status);
        $this->assertSame(TenantMembership::STATUS_SUSPENDED, $this->context()->bypass(fn () => TenantMembership::withoutTenancy()->where('user_id', $user->id)->value('status')));
        $this->post("/t/acme/employees/{$e->public_id}/lifecycle", ['action' => 'confirm', 'date' => '2026-08-01'])->assertSessionHasErrors('action');

        $this->post("/t/acme/employees/{$e->public_id}/lifecycle", ['action' => 'rehire', 'date' => '2026-09-01'])->assertSessionHasNoErrors();
        $this->assertSame('active', $e->fresh()->status);
        $this->assertNull($e->fresh()->exit_date);
    }

    public function test_invite_gives_employee_sign_in_access(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $e = $this->employee($result->tenant, ['work_email' => 'neo@acme.test']);

        $this->actingAsMember($owner, $result->tenant)->post("/t/acme/employees/{$e->public_id}/invite")->assertSessionHasErrors('password');
        $this->post("/t/acme/employees/{$e->public_id}/invite", ['password' => 'Neo-Temp-Pass-1!', 'password_confirmation' => 'Neo-Temp-Pass-1!'])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertNotNull($e->user_id);
        $this->assertSame('neo@acme.test', $e->user->email);
        $this->assertTrue($e->user->mustChangePassword());
        $this->assertSame('active', $e->user->membershipFor($result->tenant)->status);
        $this->post("/t/acme/employees/{$e->public_id}/invite")->assertSessionHasErrors('action');
    }

    public function test_sensitive_fields_require_permission(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $manager = $this->member($result->tenant, ['hr_manager']);
        $this->asTenant($result->tenant, fn () => \App\Models\Role::where('key', 'hr_manager')->first()->permissions()->detach(\App\Models\Permission::where('key', 'employees.sensitive')->value('id')));
        app(\App\Services\Access\TenantAccess::class)->flush();
        $e = $this->employee($result->tenant, ['bank_account_number' => '999988887777']);

        $this->actingAsMember($manager, $result->tenant)->get("/t/acme/employees/{$e->public_id}")->assertOk()
            ->assertSee(__('employees.sensitive_hidden'))->assertDontSee('7777');
        $this->put("/t/acme/employees/{$e->public_id}", [
            'first_name' => $e->first_name, 'employment_type' => 'full_time', 'date_of_joining' => $e->date_of_joining->toDateString(), 'bank_account_number' => '111122223333',
        ])->assertSessionHasNoErrors();
        $this->assertSame('999988887777', $e->fresh()->bank_account_number, 'Sensitive field unchanged without permission');
    }

    public function test_csv_import_is_all_or_nothing_and_export_is_formula_safe(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->asTenant($result->tenant, fn () => Department::create(['name' => 'Ops', 'code' => 'OPS']));
        $this->actingAsMember($owner, $result->tenant);
        $this->get('/t/acme/employees/import')->assertOk();

        $bad = "employee_code,first_name,last_name,work_email,date_of_joining,department,manager_code\nE1,Ann,One,ann@x.test,2026-01-01,Ops,\nE2,,Two,bob@x.test,2026-01-01,Nope,E9\n";
        $this->post('/t/acme/employees/import', ['file' => UploadedFile::fake()->createWithContent('e.csv', $bad)])->assertSessionHas('import_errors');
        $this->assertSame(0, $this->asTenant($result->tenant, fn () => Employee::count()));

        $good = "employee_code,first_name,last_name,work_email,date_of_joining,department,manager_code\nE1,Ann,One,ann@x.test,2026-01-01,ops,\nE2,=cmd,Two,bob@x.test,2026-02-01,OPS,E1\n";
        $this->post('/t/acme/employees/import', ['file' => UploadedFile::fake()->createWithContent('e.csv', $good)])->assertSessionHasNoErrors()->assertRedirect();
        $this->asTenant($result->tenant, function () {
            $this->assertSame(2, Employee::count());
            $this->assertSame(Employee::where('employee_code', 'E1')->value('id'), Employee::where('employee_code', 'E2')->value('reporting_manager_id'));
        });

        $csv = $this->get('/t/acme/employees/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd", $csv);
        $this->assertStringNotContainsString(',=cmd', $csv);
    }

    public function test_org_chart_and_directory_render(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $boss = $this->employee($result->tenant, ['first_name' => 'Chief']);
        $this->employee($result->tenant, ['first_name' => 'Deputy', 'reporting_manager_id' => $boss->id]);

        $this->actingAsMember($owner, $result->tenant);
        $this->get('/t/acme/employees/org-chart')->assertOk()->assertSee('Chief Test')->assertSee('Deputy Test');
        $this->get('/t/acme/employees?status=exited')->assertOk()->assertDontSee('Chief Test');
        $this->get('/t/acme/dashboard')->assertOk()->assertSee(route('tenant.employees.index', ['tenant' => 'acme']), false);
    }

    public function test_delete_requires_code_confirmation_and_no_reports(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $boss = $this->employee($result->tenant);
        $this->employee($result->tenant, ['reporting_manager_id' => $boss->id]);
        $this->actingAsMember($owner, $result->tenant);

        $this->delete("/t/acme/employees/{$boss->public_id}", ['confirm' => 'nope'])->assertSessionHasErrors('confirm');
        $this->delete("/t/acme/employees/{$boss->public_id}", ['confirm' => $boss->employee_code])->assertSessionHasErrors('action');
        $this->assertNotNull($boss->fresh());
    }
}
