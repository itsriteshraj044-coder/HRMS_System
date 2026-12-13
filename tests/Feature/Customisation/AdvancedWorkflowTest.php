<?php

namespace Tests\Feature\Customisation;

use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Workflow;
use App\Models\WorkflowAction;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class AdvancedWorkflowTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-05-04 10:00:00'));
    }

    private function setupTenant(): array
    {
        $result = $this->provision(['slug' => 'acme', 'currency' => 'INR', 'financial_year_start_month' => 1, 'timezone' => 'UTC', 'hr_policy' => ['template_key' => 'information_technology']]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['workflows', 'leave', 'attendance', 'expenses', 'reimbursements']);
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id, 'date_of_joining' => '2025-01-01'], $empUser);
        $hrUser = $this->member($tenant, ['hr_manager']);
        $this->employee($tenant, ['first_name' => 'Hana'], $hrUser);
        $finUser = $this->member($tenant, ['employee']);
        $this->employee($tenant, ['first_name' => 'Finn'], $finUser);

        return [$tenant, $this->owner($result), $mgrUser, $empUser, $emp, $hrUser, $finUser];
    }

    public function test_leave_follows_conditional_parallel_workflow(): void
    {
        [$tenant, $owner, $mgrUser, $empUser, $emp, $hrUser, $finUser] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/workflows', ['name' => 'Leave chain'])->assertRedirect();
        $wf = $this->asTenant($tenant, fn () => Workflow::firstOrFail());
        $this->post("/t/acme/workflows/{$wf->id}/steps", ['name' => 'Manager', 'approver_type' => 'manager'])->assertSessionHasNoErrors();
        // Long leave only: HR and Finn in parallel.
        $this->post("/t/acme/workflows/{$wf->id}/steps", ['name' => 'HR', 'approver_type' => 'user', 'approver_user_id' => $hrUser->id,
            'condition_field' => 'days', 'condition_operator' => 'gt', 'condition_value' => '3'])->assertSessionHasNoErrors();
        $this->post("/t/acme/workflows/{$wf->id}/steps", ['name' => 'Finance', 'approver_type' => 'user', 'approver_user_id' => $finUser->id, 'parallel' => '1',
            'condition_field' => 'days', 'condition_operator' => 'gt', 'condition_value' => '3'])->assertSessionHasNoErrors();
        $positions = $this->asTenant($tenant, fn () => WorkflowStep::orderBy('id')->pluck('position')->all());
        $this->assertSame([1, 2, 2], $positions);
        $this->put('/t/acme/workflows/bindings', ['leave' => $wf->id])->assertSessionHasNoErrors();

        $casual = $this->asTenant($tenant, fn () => LeaveType::where('key', 'casual')->first());

        // Short leave (1 day): only the manager step applies.
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/leave/requests', ['leave_type_id' => $casual->id, 'start_date' => '2026-05-11', 'end_date' => '2026-05-11'])->assertSessionHasNoErrors();
        $short = $this->asTenant($tenant, fn () => LeaveRequest::latest('id')->first());
        $i1 = $this->asTenant($tenant, fn () => WorkflowInstance::where('subject_type', 'leave_request')->where('subject_id', $short->id)->sole());
        $this->assertEquals(1.0, $i1->context['days']);
        // Classic decision is blocked while the workflow runs.
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/leave/requests/{$short->public_id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('action');
        $this->post("/t/acme/approvals/{$i1->id}/act", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $i1->fresh()->status);
        $this->assertSame(LeaveRequest::APPROVED, $short->fresh()->status);
        $this->assertSame($mgrUser->id, $short->fresh()->decided_by_user_id);

        // Long leave (5 days): manager, then HR + Finance in parallel.
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/leave/requests', ['leave_type_id' => $casual->id, 'start_date' => '2026-05-18', 'end_date' => '2026-05-22'])->assertSessionHasNoErrors();
        $long = $this->asTenant($tenant, fn () => LeaveRequest::latest('id')->first());
        $i2 = $this->asTenant($tenant, fn () => WorkflowInstance::where('subject_id', $long->id)->where('subject_type', 'leave_request')->sole());
        $this->actingAsMember($hrUser, $tenant)->post("/t/acme/approvals/{$i2->id}/act", ['decision' => 'approve'])->assertSessionHasErrors('workflow');
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/approvals/{$i2->id}/act", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(2, $i2->fresh()->current_position);
        $this->actingAsMember($hrUser, $tenant)->get('/t/acme/approvals/inbox')->assertSee('Eli');
        $this->post("/t/acme/approvals/{$i2->id}/act", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $i2->fresh()->status, 'Finance still has to approve');
        $this->assertSame(LeaveRequest::PENDING, $long->fresh()->status);
        $this->post("/t/acme/approvals/{$i2->id}/act", ['decision' => 'approve'])->assertSessionHasErrors('workflow');
        $this->actingAsMember($finUser, $tenant)->post("/t/acme/approvals/{$i2->id}/act", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(LeaveRequest::APPROVED, $long->fresh()->status);
        $this->assertSame('6.0', (string) $this->asTenant($tenant, fn () => LeaveBalance::where('employee_id', $emp->id)->where('leave_type_id', $casual->id)->value('used')));

        // Cancelling a pending leave withdraws its workflow.
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/leave/requests', ['leave_type_id' => $casual->id, 'start_date' => '2026-05-25', 'end_date' => '2026-05-25'])->assertSessionHasNoErrors();
        $third = $this->asTenant($tenant, fn () => LeaveRequest::latest('id')->first());
        $this->post("/t/acme/leave/requests/{$third->public_id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->asTenant($tenant, fn () => WorkflowInstance::where('subject_id', $third->id)->where('subject_type', 'leave_request')->value('status')));
    }

    public function test_expense_workflow_delegation_and_escalation(): void
    {
        [$tenant, $owner, $mgrUser, $empUser, , $hrUser, $finUser] = $this->setupTenant();
        $wf = $this->asTenant($tenant, function () {
            $w = Workflow::create(['name' => 'Expenses']);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 1, 'name' => 'Manager', 'approver_type' => 'manager', 'escalate_after_hours' => 24, 'escalate_to_role_key' => 'hr_manager']);

            return $w;
        });
        $this->actingAsMember($owner, $tenant)->put('/t/acme/workflows/bindings', ['expense' => $wf->id])->assertSessionHasNoErrors();

        // Manager delegates approvals to Finn for a week.
        $this->actingAsMember($mgrUser, $tenant)->post('/t/acme/approvals/delegations', ['delegate_user_id' => $mgrUser->id, 'starts_on' => '2026-05-04', 'ends_on' => '2026-05-10'])->assertSessionHasErrors('delegate_user_id');
        $this->post('/t/acme/approvals/delegations', ['delegate_user_id' => $finUser->id, 'starts_on' => '2026-05-04', 'ends_on' => '2026-05-10', 'reason' => 'Vacation'])->assertSessionHasNoErrors();

        $meals = $this->asTenant($tenant, fn () => ExpenseCategory::create(['name' => 'Meals', 'code' => 'MEAL']));
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/expenses', ['title' => 'Team lunch', 'currency' => 'INR', 'submit' => '1', 'items' => [
            ['expense_category_id' => $meals->id, 'spent_on' => today()->toDateString(), 'description' => 'Lunch', 'amount' => '900']]])->assertSessionHasNoErrors();
        $claim = $this->asTenant($tenant, fn () => ExpenseClaim::sole());
        $instance = $this->asTenant($tenant, fn () => WorkflowInstance::where('subject_type', 'expense_claim')->sole());
        $this->assertEquals(900.0, $instance->context['amount']);

        // HR is not an approver yet; after 24h the step escalates to HR.
        $this->actingAsMember($hrUser, $tenant)->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'approve'])->assertSessionHasErrors('workflow');
        $this->travel(25)->hours();
        Artisan::call('hrms:operations-tick');
        $this->assertNotNull($instance->fresh()->escalated_at);
        $this->assertTrue($this->asTenant($tenant, fn () => WorkflowAction::where('workflow_instance_id', $instance->id)->where('decision', 'escalated')->exists()));
        Artisan::call('hrms:operations-tick');
        $this->assertSame(1, $this->asTenant($tenant, fn () => WorkflowAction::where('decision', 'escalated')->count()), 'Escalates once');

        // The delegate rejects on the manager's behalf.
        $this->actingAsMember($finUser, $tenant)->get("/t/acme/approvals/{$instance->id}")->assertOk();
        $this->post("/t/acme/approvals/{$instance->id}/act", ['decision' => 'reject', 'comment' => 'Over policy'])->assertSessionHasNoErrors();
        $action = $this->asTenant($tenant, fn () => WorkflowAction::where('decision', 'rejected')->sole());
        $this->assertSame($mgrUser->id, $action->on_behalf_of_user_id);
        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame('Over policy', $claim->fresh()->decision_note);
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/approvals/{$instance->id}")->assertSee(__('workflows.on_behalf', ['name' => $mgrUser->name]));
    }

    public function test_removing_a_step_keeps_parallel_groups(): void
    {
        [$tenant, $owner, , , , $hrUser, $finUser] = $this->setupTenant();
        $wf = $this->asTenant($tenant, function () use ($hrUser, $finUser) {
            $w = Workflow::create(['name' => 'X']);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 1, 'name' => 'A', 'approver_type' => 'manager']);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 2, 'name' => 'B', 'approver_type' => 'user', 'approver_user_id' => $hrUser->id]);
            WorkflowStep::create(['workflow_id' => $w->id, 'position' => 2, 'name' => 'C', 'approver_type' => 'user', 'approver_user_id' => $finUser->id]);

            return $w;
        });
        $a = $this->asTenant($tenant, fn () => WorkflowStep::where('name', 'A')->value('id'));
        $this->actingAsMember($owner, $tenant)->delete("/t/acme/workflows/{$wf->id}/steps/{$a}")->assertRedirect();
        $this->assertSame(['B' => 1, 'C' => 1], $this->asTenant($tenant, fn () => WorkflowStep::orderBy('name')->pluck('position', 'name')->all()));
    }
}
