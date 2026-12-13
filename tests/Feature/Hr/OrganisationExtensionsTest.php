<?php

namespace Tests\Feature\Hr;

use App\Models\BusinessUnit;
use App\Models\Employee;
use App\Models\EmployeeEducation;
use App\Models\LegalEntity;
use App\Support\Spreadsheet\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class OrganisationExtensionsTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    public function test_legal_entities_business_units_on_employees(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        $owner = $this->owner($result);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'last_name' => 'Stone']);
        $this->actingAsMember($owner, $tenant)->post('/t/acme/organization/legal-entities', ['name' => 'Acme India Pvt Ltd', 'code' => 'ACME-IN', 'registration_number' => 'U12345', 'country_code' => 'IN', 'is_active' => '1'])->assertRedirect();
        $this->post('/t/acme/organization/business-units', ['name' => 'Retail', 'code' => 'RTL', 'is_active' => '1'])->assertRedirect();
        $le = $this->asTenant($tenant, fn () => LegalEntity::firstOrFail());
        $bu = $this->asTenant($tenant, fn () => BusinessUnit::firstOrFail());
        $this->get('/t/acme/organization/legal-entities')->assertOk()->assertSee('Acme India Pvt Ltd');

        $this->put("/t/acme/employees/{$emp->public_id}", ['first_name' => 'Eli', 'last_name' => 'Stone', 'employment_type' => 'full_time', 'date_of_joining' => $emp->date_of_joining->toDateString(),
            'legal_entity_id' => $le->id, 'business_unit_id' => $bu->id])->assertSessionHasNoErrors();
        $this->get("/t/acme/employees/{$emp->public_id}")->assertOk()->assertSee('Acme India Pvt Ltd')->assertSee('Retail');
        $this->delete('/t/acme/organization/legal-entities/'.$le->id)->assertSessionHasErrors('record');
    }

    public function test_education_and_experience_by_self_and_hr(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        $owner = $this->owner($result);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli'], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        $this->actingAsMember($empUser, $tenant)->post("/t/acme/employees/{$emp->public_id}/educations", ['qualification' => 'B.Tech', 'institution' => 'IIT', 'start_year' => 2014, 'end_year' => 2012])->assertSessionHasErrors('end_year');
        $this->post("/t/acme/employees/{$emp->public_id}/educations", ['qualification' => 'B.Tech', 'institution' => 'IIT', 'start_year' => 2010, 'end_year' => 2014])->assertSessionHasNoErrors();
        $this->post("/t/acme/employees/{$emp->public_id}/experiences", ['company' => 'Globex', 'title' => 'Engineer', 'start_date' => '2015-01-01', 'end_date' => '2019-06-30'])->assertSessionHasNoErrors();
        $this->get("/t/acme/employees/{$emp->public_id}")->assertOk()->assertSee('B.Tech')->assertSee('Globex');

        $this->actingAsMember($otherUser, $tenant)->post("/t/acme/employees/{$emp->public_id}/educations", ['qualification' => 'X', 'institution' => 'Y'])->assertForbidden();
        $ed = $this->asTenant($tenant, fn () => EmployeeEducation::firstOrFail());
        $this->delete("/t/acme/employees/{$emp->public_id}/educations/{$ed->id}")->assertForbidden();
        $this->actingAsMember($owner, $tenant)->delete("/t/acme/employees/{$emp->public_id}/educations/{$ed->id}")->assertRedirect();
        $this->assertSame(0, $this->asTenant($tenant, fn () => EmployeeEducation::count()));
    }

    public function test_xlsx_employee_import_and_export(): void
    {
        $result = $this->provision(['slug' => 'acme']);
        $tenant = $result->tenant;
        $owner = $this->owner($result);
        $file = Xlsx::write([['employee_code', 'first_name', 'last_name', 'date_of_joining', 'employment_type'], ['X-1', 'Asha', 'Rao', '2026-01-15', 'full_time'], ['X-2', 'Bilal', 'Khan', '2026-02-01', 'contract']]);
        $this->actingAsMember($owner, $tenant)->post('/t/acme/employees/import', ['file' => UploadedFile::fake()->createWithContent('people.xlsx', $file)])
            ->assertRedirect('/t/acme/employees')->assertSessionHas('status', __('employees.imported', ['count' => 2]));
        $this->assertSame('contract', $this->asTenant($tenant, fn () => Employee::where('employee_code', 'X-2')->value('employment_type')));
        $this->post('/t/acme/employees/import', ['file' => UploadedFile::fake()->createWithContent('evil.xlsx', '<?php echo 1;')])->assertSessionHasErrors('file');

        $res = $this->get('/t/acme/employees/export?format=xlsx');
        $res->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $res->getContent());
        $rows = Xlsx::read($tmp);
        @unlink($tmp);
        $this->assertSame('employee_code', $rows[0][0]);
        $this->assertContains('Asha', array_column($rows, 1));
    }

    public function test_xlsx_reader_converts_date_cells(): void
    {
        $this->assertSame('2026-01-15', (fn () => $this->serialToDate(46037.0))->call(new class
        {
            public function serialToDate(float $s): string
            {
                return (new \ReflectionMethod(Xlsx::class, 'serialToDate'))->invoke(null, $s);
            }
        }));
        $this->assertSame('AA', Xlsx::columnName(26));
        $this->assertSame(27, Xlsx::columnIndex('AB'));
    }
}
