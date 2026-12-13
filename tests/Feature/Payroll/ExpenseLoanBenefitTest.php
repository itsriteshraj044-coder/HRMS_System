<?php

namespace Tests\Feature\Payroll;

use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\Loan;
use App\Models\Reimbursement;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class ExpenseLoanBenefitTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(): array
    {
        Notification::fake();
        Storage::fake(config('hrms.tenant_disk'));
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(\App\Services\Modules\ModuleManager::class)->enable($tenant, ['expenses', 'reimbursements', 'loans', 'benefits', 'payroll']);
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);

        return [$result, $tenant, $mgrUser, $empUser, $emp, $this->owner($result)];
    }

    public function test_expense_claim_rules_approval_and_reimbursement(): void
    {
        [, $tenant, $mgrUser, $empUser, $emp, $owner] = $this->setupTenant();
        [$travel, $meals] = $this->asTenant($tenant, fn () => [
            ExpenseCategory::create(['name' => 'Travel', 'code' => 'TRV', 'requires_receipt' => true]),
            ExpenseCategory::create(['name' => 'Meals', 'code' => 'MEAL', 'max_amount_minor' => 100000]),
        ]);

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/expenses/my')->assertOk();
        $this->post('/t/acme/expenses', ['title' => 'Client visit', 'currency' => 'INR', 'submit' => '1', 'items' => [
            ['expense_category_id' => $meals->id, 'spent_on' => today()->toDateString(), 'description' => 'Dinner', 'amount' => '1500'],
        ]])->assertSessionHasErrors('items.0.amount');
        $this->post('/t/acme/expenses', ['title' => 'Client visit', 'currency' => 'INR', 'submit' => '1', 'items' => [
            ['expense_category_id' => $travel->id, 'spent_on' => today()->toDateString(), 'description' => 'Cab', 'amount' => '800'],
        ]])->assertSessionHasErrors('items.0.receipt');
        $this->assertSame(0, $this->asTenant($tenant, fn () => ExpenseClaim::count()), 'Rolled back');

        $this->post('/t/acme/expenses', ['title' => 'Client visit', 'currency' => 'INR', 'submit' => '1', 'items' => [
            ['expense_category_id' => $travel->id, 'spent_on' => today()->toDateString(), 'description' => 'Cab', 'amount' => '800', 'receipt' => UploadedFile::fake()->createWithContent('r.pdf', "%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF")],
            ['expense_category_id' => $meals->id, 'spent_on' => today()->toDateString(), 'description' => 'Lunch', 'amount' => '450.50'],
        ]])->assertSessionHasNoErrors();
        $claim = $this->asTenant($tenant, fn () => ExpenseClaim::with('items')->firstOrFail());
        $this->assertSame(125050, $claim->total_minor);
        $this->assertSame('submitted', $claim->status);
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);

        $receiptItem = $claim->items->firstWhere('receipt_path', '!=', null);
        $this->post("/t/acme/expenses/{$claim->public_id}/decision", ['decision' => 'approve'])->assertForbidden();
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/expenses/approvals')->assertOk()->assertSee('Client visit');
        $this->get("/t/acme/expenses/receipts/{$receiptItem->id}")->assertOk();
        $this->post("/t/acme/expenses/{$claim->public_id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, RequestDecidedNotification::class);
        $r = $this->asTenant($tenant, fn () => Reimbursement::firstOrFail());
        $this->assertSame(125050, $r->amount_minor);

        $stranger = $this->member($tenant, ['employee']);
        $this->actingAsMember($stranger, $tenant)->get("/t/acme/expenses/receipts/{$receiptItem->id}")->assertNotFound();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/reimbursements')->assertOk();
        $this->post("/t/acme/reimbursements/{$r->id}/pay", ['method' => 'bank_transfer', 'reference' => 'UTR9'])->assertSessionHasNoErrors();
        $this->assertSame('reimbursed', $claim->fresh()->status);
        $this->get('/t/acme/expenses')->assertOk()->assertSee('Client visit');
        $this->get('/t/acme/expenses/categories')->assertOk();
    }

    public function test_loan_request_approval_emi_and_manual_repayment(): void
    {
        [, $tenant, , $empUser, $emp, $owner] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/loans/my')->assertOk();
        $this->post('/t/acme/loans', ['kind' => 'loan', 'amount' => '120000', 'installments' => 12, 'reason' => 'Home repair'])->assertSessionHasNoErrors();
        $loan = $this->asTenant($tenant, fn () => Loan::firstOrFail());
        $this->get('/t/acme/loans')->assertForbidden();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/loans')->assertOk()->assertSee('Home repair');
        $this->post("/t/acme/loans/{$loan->public_id}/decision", ['decision' => 'approve', 'interest' => '10', 'start_period' => '2026-07'])->assertSessionHasNoErrors();
        $loan->refresh();
        // 120,000 + 10% × 12/12 = 132,000 → 11,000 per month
        $this->assertSame(13200000, $loan->total_payable_minor);
        $this->assertSame(1100000, $loan->emi_minor);
        $this->post("/t/acme/loans/{$loan->public_id}/repayments", ['amount' => '200000'])->assertSessionHasErrors('amount');
        $this->post("/t/acme/loans/{$loan->public_id}/repayments", ['amount' => '132000'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $loan->fresh()->status);
    }

    public function test_benefit_self_enrolment_and_admin_management(): void
    {
        [, $tenant, , $empUser, $emp, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/benefits/plans', ['name' => 'Gym', 'category' => 'wellness', 'currency' => 'INR', 'employee_contribution' => '500', 'employer_contribution' => '500', 'self_enroll' => '1'])->assertSessionHasNoErrors();
        $plan = $this->asTenant($tenant, fn () => BenefitPlan::firstOrFail());

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/benefits')->assertOk()->assertSee('Gym');
        $this->post("/t/acme/benefits/plans/{$plan->id}/enroll", ['start_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post("/t/acme/benefits/plans/{$plan->id}/enroll", ['start_date' => today()->toDateString()])->assertSessionHasErrors('action');
        $this->post('/t/acme/benefits/plans', ['name' => 'X', 'category' => 'other', 'currency' => 'INR'])->assertForbidden();
        $en = $this->asTenant($tenant, fn () => BenefitEnrollment::firstOrFail());
        $this->post("/t/acme/benefits/enrollments/{$en->id}/end", ['end_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('ended', $en->fresh()->status);

        $this->actingAsMember($owner, $tenant)->post('/t/acme/benefits/enrollments', ['plan_id' => $plan->id, 'employee_id' => $emp->id, 'start_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->asTenant($tenant, fn () => BenefitEnrollment::where('status', 'enrolled')->count()));
    }
}
