<?php

namespace Tests\Feature\Payroll;

use App\Models\AttendanceRecord;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Loan;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Reimbursement;
use App\Models\SalaryComponent;
use App\Models\Shift;
use App\Notifications\Hr\PayslipAvailableNotification;
use App\Services\Payroll\FinanceService;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\SalaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-06-10 10:00:00'));
    }

    /** Tenant with Mon–Fri shift (June 2026 has 22 working days) and standard components. */
    private function setupPayroll(): array
    {
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR', 'timezone' => 'UTC', 'industry_key' => 'other']);
        $tenant = $result->tenant;
        app(\App\Services\Modules\ModuleManager::class)->enable($tenant, ['payroll', 'leave', 'attendance', 'loans', 'reimbursements', 'expenses', 'benefits']);
        $this->asTenant($tenant, function () {
            Shift::query()->update(['is_default' => false]);
            Shift::create(['name' => 'Day', 'code' => 'DAY', 'start_time' => '09:00', 'end_time' => '18:00', 'weekly_off' => [6, 7], 'is_default' => true]);
            SalaryComponent::create(['name' => 'Basic', 'code' => 'BASIC', 'type' => 'earning', 'calculation' => 'fixed', 'is_basic' => true, 'sort_order' => 1]);
            SalaryComponent::create(['name' => 'HRA', 'code' => 'HRA', 'type' => 'earning', 'calculation' => 'percent_of_basic', 'percent_bp' => 4000, 'sort_order' => 2]);
            SalaryComponent::create(['name' => 'Special', 'code' => 'SPL', 'type' => 'earning', 'calculation' => 'fixed', 'sort_order' => 3]);
            SalaryComponent::create(['name' => 'Provident Fund', 'code' => 'PF', 'type' => 'deduction', 'calculation' => 'percent_of_basic', 'percent_bp' => 1200, 'prorate' => true, 'sort_order' => 4]);
            SalaryComponent::create(['name' => 'Employer PF', 'code' => 'EPF', 'type' => 'employer_contribution', 'calculation' => 'percent_of_basic', 'percent_bp' => 1200, 'sort_order' => 5]);
            SalaryComponent::create(['name' => 'Professional tax', 'code' => 'PT', 'type' => 'deduction', 'calculation' => 'fixed', 'prorate' => false, 'sort_order' => 6]);
        });

        return [$result, $tenant, $this->owner($result)];
    }

    private function components($tenant): array
    {
        return $this->asTenant($tenant, fn () => SalaryComponent::pluck('id', 'code')->all());
    }

    public function test_salary_breakdown_derives_percentage_components(): void
    {
        [, $tenant, $owner] = $this->setupPayroll();
        $emp = $this->employee($tenant, ['first_name' => 'Asha', 'date_of_joining' => '2025-01-01']);
        $c = $this->components($tenant);

        $this->actingAsMember($owner, $tenant)->get("/t/acme/payroll/salaries/{$emp->public_id}")->assertOk();
        $this->post("/t/acme/payroll/salaries/{$emp->public_id}", [
            'currency' => 'INR', 'effective_from' => '2026-01-01',
            'amounts' => [$c['BASIC'] => '50000', $c['SPL'] => '10000', $c['PT'] => '200'],
        ])->assertSessionHasNoErrors();

        $salary = $this->asTenant($tenant, fn () => app(SalaryService::class)->current($emp));
        $byCode = collect($salary->components)->keyBy('code');
        $this->assertSame(2000000, $byCode['HRA']['monthly_minor']);
        $this->assertSame(600000, $byCode['PF']['monthly_minor']);
        $this->assertSame(8000000, $salary->monthlyTotal('earning'));
        $this->assertSame((8000000 + 600000) * 12, $salary->annual_ctc_minor);

        $this->post("/t/acme/payroll/salaries/{$emp->public_id}", ['currency' => 'INR', 'effective_from' => '2026-01-01', 'amounts' => [$c['SPL'] => '10000']])
            ->assertSessionHasErrors('components.'.$c['BASIC']);
    }

    public function test_full_cycle_with_proration_lop_loan_reimbursement_benefit_and_release(): void
    {
        [, $tenant, $owner] = $this->setupPayroll();
        $c = $this->components($tenant);
        $empUser = $this->member($tenant, ['employee']);
        $full = $this->employee($tenant, ['first_name' => 'Full', 'date_of_joining' => '2025-01-01', 'bank_account_number' => '123456789'], $empUser);
        $joiner = $this->employee($tenant, ['first_name' => 'Joiner', 'date_of_joining' => '2026-06-15']);
        $svc = app(SalaryService::class);
        $this->asTenant($tenant, function () use ($svc, $full, $joiner, $c) {
            $svc->revise($full, 'INR', '2026-01-01', [$c['BASIC'] => 4400000, $c['PT'] => 20000]);
            $svc->revise($joiner, 'INR', '2026-06-15', [$c['BASIC'] => 2200000]);

            // 1 day unpaid leave + 1 absence for Full → LOP 2 of 22 days
            $unpaid = LeaveType::create(['key' => 'lwp', 'name' => 'Leave without pay', 'is_paid' => false]);
            LeaveRequest::create(['employee_id' => $full->id, 'leave_type_id' => $unpaid->id, 'start_date' => '2026-06-03', 'end_date' => '2026-06-03', 'days' => '1', 'balance_year' => 2026, 'status' => 'approved']);
            AttendanceRecord::create(['employee_id' => $full->id, 'work_date' => '2026-06-04', 'status' => 'absent', 'source' => 'system']);

            $fin = app(FinanceService::class);
            $loan = $fin->requestLoan($full, 'advance', 'INR', '30000', 3, 'Medical');
            $fin->approveLoan($loan, \App\Models\User::factory()->create(), 0, '2026-06', null);
            Reimbursement::create(['employee_id' => $full->id, 'currency' => 'INR', 'amount_minor' => 150000]);
            $plan = BenefitPlan::create(['name' => 'Health', 'category' => 'health', 'currency' => 'INR', 'employee_contribution_minor' => 50000, 'employer_contribution_minor' => 100000]);
            $fin->enroll($plan, $full, '2026-01-01');
        });

        $this->actingAsMember($owner, $tenant)->post('/t/acme/payroll/runs', ['period' => '2026-06', 'currency' => 'INR'])->assertRedirect();
        $run = $this->asTenant($tenant, fn () => PayrollRun::firstOrFail());
        $this->post("/t/acme/payroll/runs/{$run->public_id}/adjustments", ['employee_id' => $full->id, 'type' => 'earning', 'label' => 'Spot bonus', 'amount' => '5000'])->assertSessionHasNoErrors();
        $this->post('/t/acme/payroll/runs', ['period' => '2026-06', 'currency' => 'INR'])->assertSessionHasErrors('period');

        $this->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'process'])->assertSessionHasNoErrors();
        $slips = $this->asTenant($tenant, fn () => Payslip::where('payroll_run_id', $run->id)->get()->keyBy('employee_id'));

        $f = $slips[$full->id];
        $items = collect($f->items)->keyBy('code');
        $this->assertSame('22.0', (string) $f->working_days);
        $this->assertSame('2.0', (string) $f->lop_days);
        $this->assertSame('20.0', (string) $f->payable_days);
        $this->assertSame(4000000, $items['BASIC']['amount_minor'], '44,000 × 20/22');
        $this->assertSame(1600000, $items['HRA']['amount_minor']);
        $this->assertSame(480000, $items['PF']['amount_minor']);
        $this->assertSame(20000, $items['PT']['amount_minor'], 'Not prorated');
        $this->assertSame(1000000, collect($f->items)->firstWhere('source', 'loan')['amount_minor']);
        $this->assertSame(150000, collect($f->items)->firstWhere('source', 'reimbursement')['amount_minor']);
        $this->assertSame(500000, collect($f->items)->firstWhere('source', 'adjustment')['amount_minor']);
        $this->assertSame(4000000 + 1600000 + 150000 + 500000, $f->gross_minor);
        $this->assertSame(480000 + 20000 + 1000000 + 50000, $f->deductions_minor);
        $this->assertSame(480000 + 100000, $f->employer_contributions_minor);

        $j = $slips[$joiner->id];
        $this->assertSame('12.0', (string) $j->payable_days, 'Joined Mon 15 June: 12 working days');
        $this->assertSame(1200000, collect($j->items)->firstWhere('code', 'BASIC')['amount_minor']);

        // Employee cannot see the payslip before release.
        $this->actingAsMember($empUser, $tenant)->get("/t/acme/payslips/{$f->public_id}")->assertForbidden();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'process'])->assertSessionHasErrors('action');
        $this->post("/t/acme/payroll/runs/{$run->public_id}/adjustments", ['employee_id' => $full->id, 'type' => 'earning', 'label' => 'Late', 'amount' => '1'])->assertSessionHasErrors('action');
        $csv = $this->get("/t/acme/payroll/runs/{$run->public_id}/bank-file")->assertOk()->streamedContent();
        $this->assertStringContainsString('123456789', $csv);

        $this->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'paid'])->assertSessionHasNoErrors();
        $this->asTenant($tenant, function () use ($full) {
            $loan = Loan::where('employee_id', $full->id)->first();
            $this->assertSame(2000000, $loan->outstanding_minor);
            $this->assertSame(1, $loan->repayments()->count());
            $this->assertSame('paid', Reimbursement::where('employee_id', $full->id)->value('status'));
        });
        Notification::assertSentTo($empUser, PayslipAvailableNotification::class);

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/payslips')->assertOk()->assertSee('June 2026');
        $this->get("/t/acme/payslips/{$f->public_id}")->assertOk()->assertSee('Provident Fund');
        $pdf = $this->get("/t/acme/payslips/{$f->public_id}/pdf")->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get("/t/acme/payslips/{$j->public_id}")->assertForbidden();
        $this->get('/t/acme/payroll/runs')->assertForbidden();
    }

    public function test_approval_requires_permission_and_cancel_releases_items(): void
    {
        [, $tenant, $owner] = $this->setupPayroll();
        $c = $this->components($tenant);
        $emp = $this->employee($tenant, ['date_of_joining' => '2025-01-01']);
        $this->asTenant($tenant, function () use ($emp, $c) {
            app(SalaryService::class)->revise($emp, 'INR', '2026-01-01', [$c['BASIC'] => 1000000]);
            Reimbursement::create(['employee_id' => $emp->id, 'currency' => 'INR', 'amount_minor' => 1000]);
        });
        $run = $this->asTenant($tenant, fn () => app(PayrollService::class)->process(app(PayrollService::class)->createRun('2026-06', 'INR')));
        $this->assertSame('scheduled', $this->asTenant($tenant, fn () => Reimbursement::value('status')));

        $payrollManager = $this->member($tenant, ['payroll_manager']);
        $this->asTenant($tenant, fn () => \App\Models\Role::where('key', 'payroll_manager')->first()->permissions()->detach(\App\Models\Permission::where('key', 'payroll.approve')->value('id')));
        app(\App\Services\Access\TenantAccess::class)->flush();
        $this->actingAsMember($payrollManager, $tenant)->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'approve'])->assertForbidden();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/payroll/runs/{$run->public_id}/action", ['action' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $this->asTenant($tenant, fn () => Reimbursement::value('status')));
        $this->assertSame(0, $this->asTenant($tenant, fn () => Payslip::count()));
        $this->post('/t/acme/payroll/runs', ['period' => '2026-06', 'currency' => 'INR'])->assertSessionHasNoErrors();
    }

    public function test_pages_render_and_component_rules(): void
    {
        [, $tenant, $owner] = $this->setupPayroll();
        $this->actingAsMember($owner, $tenant);
        foreach (['/t/acme/payroll/components', '/t/acme/payroll/salaries', '/t/acme/payroll/runs'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post('/t/acme/payroll/components', ['name' => 'Bad basic', 'code' => 'BB', 'type' => 'deduction', 'calculation' => 'fixed', 'is_basic' => '1'])->assertSessionHasErrors('is_basic');
        $this->post('/t/acme/payroll/components', ['name' => 'Bonus', 'code' => 'BONUS', 'type' => 'earning', 'calculation' => 'percent_of_gross', 'percent' => '8.33', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(833, $this->asTenant($tenant, fn () => SalaryComponent::where('code', 'BONUS')->value('percent_bp')));
    }
}
