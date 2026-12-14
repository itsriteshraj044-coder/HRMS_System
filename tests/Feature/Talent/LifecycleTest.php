<?php

namespace Tests\Feature\Talent;

use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\EmployeeChecklist;
use App\Models\EmployeeChecklistTask;
use App\Models\ExitInterview;
use App\Models\FinalSettlement;
use App\Models\Loan;
use App\Models\Resignation;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class LifecycleTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug, 'currency' => 'INR']);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['onboarding', 'offboarding', 'loans']);
        $mgrUser = $this->member($tenant, ['reporting_manager']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);

        return [$result, $tenant, $mgrUser, $empUser, $emp, $this->owner($result)];
    }

    public function test_onboarding_templates_checklists_and_task_permissions(): void
    {
        [, $tenant, $mgrUser, $empUser, $emp, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->get('/t/acme/lifecycle/onboarding/templates')->assertOk();
        $this->post('/t/acme/lifecycle/onboarding/templates', ['name' => 'Engineering'])->assertSessionHasNoErrors();
        $tpl = $this->asTenant($tenant, fn () => ChecklistTemplate::firstOrFail());
        $this->assertTrue($tpl->is_default, 'First template becomes the default');
        foreach ([['Welcome pack', 'hr', 0], ['Meet your buddy', 'manager', 2], ['Upload documents', 'employee', 5]] as [$title, $who, $days]) {
            $this->post("/t/acme/lifecycle/templates/{$tpl->id}/items", ['title' => $title, 'assignee' => $who, 'due_offset_days' => $days])->assertSessionHasNoErrors();
        }

        $this->post('/t/acme/lifecycle/onboarding', ['employee_id' => $emp->id, 'checklist_template_id' => $tpl->id, 'reference_date' => '2026-12-01'])->assertRedirect();
        $checklist = $this->asTenant($tenant, fn () => EmployeeChecklist::with('tasks')->firstOrFail());
        $this->assertCount(3, $checklist->tasks);
        $this->assertSame('2026-12-03', $checklist->tasks->firstWhere('assignee', 'manager')->due_date->toDateString());
        // Only one active checklist per type.
        $this->post('/t/acme/lifecycle/onboarding', ['employee_id' => $emp->id])->assertSessionHasErrors('action');
        $this->get('/t/acme/lifecycle/onboarding')->assertOk()->assertSee('Eli');
        $this->get("/t/acme/lifecycle/checklists/{$checklist->id}")->assertOk()->assertSee('Meet your buddy');

        $hrTask = $checklist->tasks->firstWhere('assignee', 'hr');
        $mgrTask = $checklist->tasks->firstWhere('assignee', 'manager');
        $empTask = $checklist->tasks->firstWhere('assignee', 'employee');

        // Employee sees and completes only their own task.
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/my-lifecycle')->assertOk()->assertSee('Upload documents')->assertDontSee('Welcome pack');
        $this->post("/t/acme/lifecycle/tasks/{$hrTask->id}/toggle")->assertForbidden();
        $this->post("/t/acme/lifecycle/tasks/{$mgrTask->id}/toggle")->assertForbidden();
        $this->post("/t/acme/lifecycle/tasks/{$empTask->id}/toggle")->assertSessionHasNoErrors();
        $this->assertNotNull($empTask->fresh()->completed_at);
        $this->get("/t/acme/lifecycle/checklists/{$checklist->id}")->assertForbidden();

        // Manager sees the team task.
        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/my-lifecycle')->assertOk()->assertSee('Meet your buddy');
        $this->post("/t/acme/lifecycle/tasks/{$mgrTask->id}/toggle")->assertSessionHasNoErrors();
        $this->post("/t/acme/lifecycle/tasks/{$hrTask->id}/toggle")->assertForbidden();

        $this->actingAsMember($owner, $tenant)->post("/t/acme/lifecycle/tasks/{$hrTask->id}/toggle")->assertSessionHasNoErrors();
        $this->assertSame('completed', $checklist->fresh()->status);
        // Adding a task reopens it.
        $this->post("/t/acme/lifecycle/checklists/{$checklist->id}/tasks", ['title' => 'Extra', 'assignee' => 'it'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $checklist->fresh()->status);
        // Reopen a task.
        $this->post("/t/acme/lifecycle/tasks/{$hrTask->id}/toggle")->assertSessionHasNoErrors();
        $this->assertNull($hrTask->fresh()->completed_at);
    }

    public function test_resignation_acceptance_starts_notice_and_offboarding(): void
    {
        [, $tenant, $mgrUser, $empUser, $emp, $owner] = $this->setupTenant();
        $this->asTenant($tenant, function () {
            $t = ChecklistTemplate::create(['type' => 'offboarding', 'name' => 'Exit', 'is_default' => true]);
            ChecklistTemplateItem::create(['checklist_template_id' => $t->id, 'title' => 'Return laptop', 'assignee' => 'employee', 'due_offset_days' => 0]);
        });
        $lastDay = today()->addDays(30)->toDateString();

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/my-lifecycle')->assertOk()->assertSee(__('lifecycle.resign'));
        $this->post('/t/acme/lifecycle/resign', ['requested_last_day' => today()->subDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors('requested_last_day');
        $this->post('/t/acme/lifecycle/resign', ['requested_last_day' => $lastDay, 'reason' => 'Relocating'])->assertSessionHasNoErrors();
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);
        $this->post('/t/acme/lifecycle/resign', ['requested_last_day' => $lastDay, 'reason' => 'Again'])->assertSessionHasErrors('action');
        $r = $this->asTenant($tenant, fn () => Resignation::firstOrFail());

        // Employee cannot decide; manager has view only.
        $this->post("/t/acme/lifecycle/resignations/{$r->id}/decision", ['decision' => 'accept'])->assertForbidden();
        $this->get('/t/acme/lifecycle/resignations')->assertForbidden();

        $this->actingAsMember($owner, $tenant)->get('/t/acme/lifecycle/resignations')->assertOk()->assertSee('Relocating');
        $this->post("/t/acme/lifecycle/resignations/{$r->id}/decision", ['decision' => 'accept', 'approved_last_day' => $lastDay, 'note' => 'All the best'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, RequestDecidedNotification::class);
        $emp->refresh();
        $this->assertSame('notice', $emp->status);
        $this->assertSame($lastDay, $emp->exit_date->toDateString());
        $checklist = $this->asTenant($tenant, fn () => EmployeeChecklist::where('type', 'offboarding')->with('tasks')->firstOrFail());
        $this->assertSame($lastDay, $checklist->reference_date->toDateString());
        $this->post("/t/acme/lifecycle/resignations/{$r->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('action');

        // Employee completes their offboarding task.
        $task = $checklist->tasks->first();
        $this->actingAsMember($empUser, $tenant)->post("/t/acme/lifecycle/tasks/{$task->id}/toggle")->assertSessionHasNoErrors();
        $this->assertSame('completed', $checklist->fresh()->status);
    }

    public function test_resignation_withdraw(): void
    {
        [, $tenant, , $empUser] = $this->setupTenant();
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/lifecycle/resign', ['requested_last_day' => today()->addMonth()->toDateString(), 'reason' => 'Maybe'])->assertSessionHasNoErrors();
        $r = $this->asTenant($tenant, fn () => Resignation::firstOrFail());
        $this->post("/t/acme/lifecycle/resignations/{$r->id}/withdraw")->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $r->fresh()->status);
        $this->post("/t/acme/lifecycle/resignations/{$r->id}/withdraw")->assertSessionHasErrors('action');
    }

    public function test_exit_interview_and_settlement_lifecycle(): void
    {
        [, $tenant, $mgrUser, , $emp, $owner] = $this->setupTenant();
        $loan = $this->asTenant($tenant, fn () => Loan::create(['employee_id' => $emp->id, 'currency' => 'INR', 'principal_minor' => 500000, 'installments' => 5,
            'total_payable_minor' => 500000, 'emi_minor' => 100000, 'outstanding_minor' => 300000, 'status' => 'approved']));

        $this->actingAsMember($owner, $tenant)->get("/t/acme/lifecycle/exit/{$emp->public_id}")->assertOk()
            ->assertSee(__('lifecycle.settlement.loan', ['kind' => __('loans.kinds.loan')]));

        $this->post("/t/acme/lifecycle/exit/{$emp->public_id}/interview", ['conducted_on' => today()->toDateString(), 'primary_reason' => 'career_growth',
            'would_rejoin' => '1', 'ratings' => ['manager' => 4, 'growth' => 2, 'culture' => ''], 'feedback' => 'Good team'])->assertSessionHasNoErrors();
        $ei = $this->asTenant($tenant, fn () => ExitInterview::firstOrFail());
        $this->assertTrue($ei->would_rejoin);
        $this->assertEquals(['manager' => 4, 'growth' => 2], $ei->ratings); // JSON key order is not kept by MySQL

        $items = [['label' => 'Final salary', 'type' => 'earning', 'amount' => '45000'], ['label' => 'Loan recovery', 'type' => 'deduction', 'amount' => '3000']];
        $this->post("/t/acme/lifecycle/exit/{$emp->public_id}/settlement", ['last_working_day' => today()->toDateString(), 'currency' => 'INR', 'items' => [['label' => 'Bad', 'type' => 'bonus', 'amount' => '1']]])
            ->assertSessionHasErrors('items.0.type');
        $this->post("/t/acme/lifecycle/exit/{$emp->public_id}/settlement", ['last_working_day' => today()->toDateString(), 'currency' => 'INR', 'items' => $items])->assertSessionHasNoErrors();
        $s = $this->asTenant($tenant, fn () => FinalSettlement::firstOrFail());
        $this->assertSame(4200000, $s->net_minor);
        // Re-saving updates the same draft.
        $items[0]['amount'] = '50000';
        $this->post("/t/acme/lifecycle/exit/{$emp->public_id}/settlement", ['last_working_day' => today()->toDateString(), 'currency' => 'INR', 'items' => $items])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->asTenant($tenant, fn () => FinalSettlement::count()));
        $this->assertSame(4700000, $s->fresh()->net_minor);

        $this->post("/t/acme/lifecycle/settlements/{$s->id}", ['action' => 'paid'])->assertSessionHasErrors('action');
        $this->post("/t/acme/lifecycle/settlements/{$s->id}", ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->get("/t/acme/lifecycle/exit/{$emp->public_id}")->assertOk()->assertSee(__('lifecycle.settlement.paid'));
        $this->post("/t/acme/lifecycle/settlements/{$s->id}", ['action' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $s->fresh()->status);
        $this->assertSame('closed', $loan->fresh()->status);
        $this->assertSame(0, $loan->fresh()->outstanding_minor);

        // Department scope: a manager without offboarding.view cannot open the exit page.
        $this->actingAsMember($mgrUser, $tenant)->get("/t/acme/lifecycle/exit/{$emp->public_id}")->assertForbidden();
    }

    public function test_lifecycle_records_are_isolated(): void
    {
        [, $tenantA, , , $emp, $ownerA] = $this->setupTenant('acme');
        $this->actingAsMember($ownerA, $tenantA)->post('/t/acme/lifecycle/onboarding', ['employee_id' => $emp->id])->assertRedirect();
        $checklist = $this->asTenant($tenantA, fn () => EmployeeChecklist::firstOrFail());
        $task = $this->asTenant($tenantA, fn () => EmployeeChecklistTask::create(['employee_checklist_id' => $checklist->id, 'title' => 'T', 'assignee' => 'hr']));
        auth()->logout();

        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['onboarding', 'offboarding']);
        $this->actingAsMember($this->owner($resultB), $resultB->tenant);
        $this->get("/t/beta/lifecycle/checklists/{$checklist->id}")->assertNotFound();
        $this->post("/t/beta/lifecycle/tasks/{$task->id}/toggle")->assertNotFound();
        $this->get("/t/beta/lifecycle/exit/{$emp->public_id}")->assertNotFound();
        $this->post('/t/beta/lifecycle/onboarding', ['employee_id' => $emp->id])->assertSessionHasErrors('employee_id');
        $this->assertNull($task->fresh()->completed_at);
    }
}
