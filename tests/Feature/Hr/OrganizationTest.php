<?php

namespace Tests\Feature\Hr;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Grade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_hr_policy_template_creates_departments_and_designations_at_provisioning(): void
    {
        $tenant = $this->tenant(['industry_key' => 'information_technology', 'hr_policy' => ['template_key' => 'information_technology']]);
        $this->asTenant($tenant, function () {
            $this->assertTrue(Department::where('name', 'Engineering')->exists());
            $this->assertTrue(Designation::where('name', 'Tech Lead')->exists());
            $this->assertSame(Department::count(), Department::query()->distinct()->count('code'));
        });
    }

    public function test_crud_for_each_structure_type_with_validation(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $result->tenant);

        foreach (['branches', 'departments', 'designations', 'grades', 'cost-centres'] as $type) {
            $this->get("/t/acme/organization/{$type}")->assertOk();
            $this->get("/t/acme/organization/{$type}/create")->assertOk();
        }

        $this->post('/t/acme/organization/branches', ['name' => 'Pune HQ', 'code' => 'PUN', 'country_code' => 'in', 'timezone' => 'Asia/Kolkata', 'is_head_office' => '1', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post('/t/acme/organization/branches', ['name' => 'Dup', 'code' => 'PUN'])->assertSessionHasErrors('code');
        $this->post('/t/acme/organization/branches', ['name' => 'Bad', 'code' => 'B<1>'])->assertSessionHasErrors('code');
        $this->post('/t/acme/organization/grades', ['name' => 'G1', 'code' => 'G1', 'currency' => 'INR', 'min_salary' => '900000', 'max_salary' => '500000'])->assertSessionHasErrors('max_salary');
        $this->post('/t/acme/organization/grades', ['name' => 'G1', 'code' => 'G1', 'currency' => 'inr', 'min_salary' => '500000', 'max_salary' => '900000.50'])->assertSessionHasNoErrors();

        $this->asTenant($result->tenant, function () {
            $this->assertSame('IN', Branch::where('code', 'PUN')->value('country_code'));
            $this->assertTrue(Branch::where('code', 'PUN')->value('is_head_office'));
            $this->assertSame(90000050, Grade::where('code', 'G1')->value('max_salary_minor'));
        });

        // Department hierarchy: no cycles.
        $this->post('/t/acme/organization/departments', ['name' => 'Ops', 'code' => 'OPS', 'is_active' => '1']);
        $ops = $this->asTenant($result->tenant, fn () => Department::where('code', 'OPS')->first());
        $this->post('/t/acme/organization/departments', ['name' => 'Ops North', 'code' => 'OPSN', 'parent_id' => $ops->id]);
        $north = $this->asTenant($result->tenant, fn () => Department::where('code', 'OPSN')->first());
        $this->put("/t/acme/organization/departments/{$ops->id}", ['name' => 'Ops', 'code' => 'OPS', 'parent_id' => $north->id])->assertSessionHasErrors('parent_id');
        $this->delete("/t/acme/organization/departments/{$ops->id}")->assertSessionHasErrors('record');
    }

    public function test_records_in_use_cannot_be_deleted_and_other_tenants_are_invisible(): void
    {
        $a = $this->provision(['slug' => 'acme']);
        $b = $this->provision(['slug' => 'globex']);
        $owner = $this->owner($a);
        $dept = $this->asTenant($a->tenant, fn () => Department::create(['name' => 'Sales', 'code' => 'SAL']));
        $this->employee($a->tenant, ['department_id' => $dept->id]);
        $foreign = $this->asTenant($b->tenant, fn () => Department::create(['name' => 'Secret', 'code' => 'SEC']));

        $this->actingAsMember($owner, $a->tenant);
        $this->delete("/t/acme/organization/departments/{$dept->id}")->assertSessionHasErrors('record');
        $this->get("/t/acme/organization/departments/{$foreign->id}/edit")->assertNotFound();
        $this->put("/t/acme/organization/departments/{$foreign->id}", ['name' => 'X', 'code' => 'X'])->assertNotFound();
        $this->post('/t/acme/organization/designations', ['name' => 'X', 'code' => 'X', 'department_id' => $foreign->id])->assertSessionHasErrors('department_id');
        $this->get('/t/acme/organization/departments')->assertOk()->assertDontSee('Secret');
    }

    public function test_branch_limit_and_permissions(): void
    {
        $result = $this->provision(['slug' => 'acme', 'limits' => ['max_branches' => 1]]);
        $owner = $this->owner($result);
        $this->actingAsMember($owner, $result->tenant);
        $this->post('/t/acme/organization/branches', ['name' => 'One', 'code' => 'ONE'])->assertSessionHasNoErrors();
        $this->post('/t/acme/organization/branches', ['name' => 'Two', 'code' => 'TWO'])->assertSessionHasErrors('limit');

        $employee = $this->member($result->tenant, ['employee']);
        $this->actingAsMember($employee, $result->tenant)->get('/t/acme/organization')->assertForbidden();
        $hrManager = $this->member($result->tenant, ['hr_manager']);
        $this->actingAsMember($hrManager, $result->tenant)->get('/t/acme/organization')->assertOk();
        $this->actingAsMember($hrManager, $result->tenant)->post('/t/acme/organization/branches', ['name' => 'X', 'code' => 'X'])->assertForbidden();
    }
}
