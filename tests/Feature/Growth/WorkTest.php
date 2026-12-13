<?php

namespace Tests\Feature\Growth;

use App\Models\Project;
use App\Models\Task;
use App\Models\Timesheet;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Notifications\InfoNotification;
use App\Services\Modules\ModuleManager;
use App\Services\Work\TimesheetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\EmployeeHelpers;
use Tests\TestCase;

class WorkTest extends TestCase
{
    use EmployeeHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function setupTenant(string $slug = 'acme'): array
    {
        Notification::fake();
        $result = $this->provision(['slug' => $slug]);
        $tenant = $result->tenant;
        app(ModuleManager::class)->enable($tenant, ['tasks', 'projects', 'timesheets']);
        $mgrUser = $this->member($tenant, ['reporting_manager', 'employee']);
        $mgr = $this->employee($tenant, ['first_name' => 'Maya'], $mgrUser);
        $empUser = $this->member($tenant, ['employee']);
        $emp = $this->employee($tenant, ['first_name' => 'Eli', 'reporting_manager_id' => $mgr->id], $empUser);
        $otherUser = $this->member($tenant, ['employee']);
        $other = $this->employee($tenant, ['first_name' => 'Ola'], $otherUser);

        return [$result, $tenant, $mgrUser, $mgr, $empUser, $emp, $otherUser, $other, $this->owner($result)];
    }

    public function test_task_visibility_assignment_and_status(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp, $otherUser, $other] = $this->setupTenant();

        // Manager assigns to a report; cannot assign to an unrelated employee.
        $this->actingAsMember($mgrUser, $tenant)->post('/t/acme/tasks', ['title' => 'Prepare report', 'assignee_employee_id' => $emp->id, 'priority' => 'high', 'due_on' => today()->subDay()->toDateString()])
            ->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, InfoNotification::class, fn ($n) => $n->kind === 'task_assigned');
        $this->post('/t/acme/tasks', ['title' => 'Nope', 'assignee_employee_id' => $other->id, 'priority' => 'low'])->assertSessionHasErrors('assignee_employee_id');
        $task = $this->asTenant($tenant, fn () => Task::firstOrFail());
        $this->assertTrue($task->isOverdue());

        // Employee sees it, changes status, can't edit it, can comment.
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/tasks')->assertOk()->assertSee('Prepare report');
        $this->get("/t/acme/tasks/{$task->public_id}")->assertOk();
        $this->post("/t/acme/tasks/{$task->public_id}/status", ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->put("/t/acme/tasks/{$task->public_id}", ['title' => 'Changed', 'priority' => 'low'])->assertForbidden();
        $this->post("/t/acme/tasks/{$task->public_id}/comments", ['body' => 'On it'])->assertSessionHasNoErrors();
        // Employees can only assign to themselves.
        $this->post('/t/acme/tasks', ['title' => 'Personal', 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->assertSame($emp->id, $this->asTenant($tenant, fn () => Task::where('title', 'Personal')->value('assignee_employee_id')));
        $this->post('/t/acme/tasks', ['title' => 'Push', 'priority' => 'low', 'assignee_employee_id' => $other->id])->assertSessionHasErrors('assignee_employee_id');
        $this->post('/t/acme/tasks', ['title' => 'Sub', 'priority' => 'low', 'parent_task_id' => $task->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->asTenant($tenant, fn () => $task->subtasks()->count()));

        // Unrelated employee cannot see it.
        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/tasks/{$task->public_id}")->assertForbidden();
        $this->post("/t/acme/tasks/{$task->public_id}/status", ['status' => 'done'])->assertForbidden();
        $this->get('/t/acme/tasks?view=team')->assertOk()->assertDontSee('Prepare report');

        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/tasks/{$task->public_id}/status", ['status' => 'done'])->assertSessionHasNoErrors();
        $this->assertNotNull($task->fresh()->completed_at);
        $this->assertFalse($task->fresh()->isOverdue());
        $this->delete("/t/acme/tasks/{$task->public_id}")->assertRedirect('/t/acme/tasks');
        $this->assertSame(0, $this->asTenant($tenant, fn () => Task::where('title', 'Sub')->count()), 'Subtasks are removed with the parent');
    }

    public function test_projects_members_and_board(): void
    {
        [, $tenant, , , $empUser, $emp, $otherUser, $other, $owner] = $this->setupTenant();
        $this->actingAsMember($owner, $tenant)->post('/t/acme/projects', ['name' => 'Website', 'code' => 'web-1', 'status' => 'active', 'is_billable' => '1', 'budget_hours' => 100])->assertSessionHasNoErrors();
        $project = $this->asTenant($tenant, fn () => Project::firstOrFail());
        $this->assertSame('WEB-1', $project->code);
        $this->post('/t/acme/projects', ['name' => 'Dup', 'code' => 'WEB-1', 'status' => 'active'])->assertSessionHasErrors('code');
        $this->post("/t/acme/projects/{$project->public_id}/members", ['employee_ids' => [$emp->id]])->assertSessionHasNoErrors();
        $this->post('/t/acme/tasks', ['title' => 'Design homepage', 'project_id' => $project->id, 'assignee_employee_id' => $emp->id, 'priority' => 'medium'])->assertSessionHasNoErrors();

        // Member sees the project and its board; non-member doesn't.
        $this->actingAsMember($empUser, $tenant)->get('/t/acme/projects')->assertOk()->assertSee('Website');
        $this->get("/t/acme/projects/{$project->public_id}")->assertOk()->assertSee('Design homepage');
        $this->get("/t/acme/projects/{$project->public_id}/edit")->assertForbidden();
        $this->actingAsMember($otherUser, $tenant)->get("/t/acme/projects/{$project->public_id}")->assertForbidden();
        $this->get('/t/acme/projects')->assertOk()->assertDontSee('Website');
        $this->post('/t/acme/projects', ['name' => 'X', 'code' => 'X', 'status' => 'active'])->assertForbidden();
    }

    public function test_weekly_timesheet_submit_and_approve(): void
    {
        [, $tenant, $mgrUser, , $empUser, $emp, , , $owner] = $this->setupTenant();
        $project = $this->asTenant($tenant, fn () => Project::create(['name' => 'Client A', 'code' => 'CA', 'is_billable' => true]));
        $closed = $this->asTenant($tenant, fn () => Project::create(['name' => 'Old', 'code' => 'OLD', 'status' => 'completed']));
        $week = TimesheetService::weekStart(today())->toDateString();

        $this->actingAsMember($empUser, $tenant)->get('/t/acme/timesheets')->assertOk()->assertSee('Client A')->assertDontSee('Old');
        $this->post('/t/acme/timesheets', ['week' => $week, 'rows' => [['project_id' => $closed->id, 'hours' => ['8', '', '', '', '', '', '']]]])->assertSessionHasErrors('rows.0.project_id');
        $this->post('/t/acme/timesheets', ['week' => $week, 'rows' => [['project_id' => $project->id, 'hours' => ['abc', '', '', '', '', '', '']]]])->assertSessionHasErrors('entries');
        $this->post('/t/acme/timesheets', ['week' => $week, 'rows' => [
            ['project_id' => $project->id, 'hours' => ['20', '', '', '', '', '', '']],
            ['project_id' => '', 'hours' => ['5', '', '', '', '', '', '']],
        ]])->assertSessionHasErrors('entries');
        $this->post('/t/acme/timesheets', ['week' => $week, 'rows' => [
            ['project_id' => $project->id, 'description' => 'Build', 'hours' => ['7:30', '8', '', '', '', '', '']],
            ['project_id' => '', 'description' => 'Admin', 'hours' => ['0.5', '', '', '', '', '', '']],
        ]])->assertSessionHasNoErrors();
        $sheet = $this->asTenant($tenant, fn () => Timesheet::firstOrFail());
        $this->assertSame('draft', $sheet->status);
        $this->assertSame(960, $sheet->total_minutes);
        $this->assertSame(930, $sheet->billable_minutes);

        $this->post('/t/acme/timesheets', ['week' => $week, 'submit' => '1', 'rows' => [['project_id' => $project->id, 'hours' => ['8', '8', '8', '8', '8', '', '']]]])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $sheet->fresh()->status);
        $this->assertSame(2400, $sheet->fresh()->total_minutes);
        Notification::assertSentTo($mgrUser, RequestSubmittedNotification::class);
        $this->post('/t/acme/timesheets', ['week' => $week, 'rows' => [['project_id' => $project->id, 'hours' => ['1', '', '', '', '', '', '']]]])->assertSessionHasErrors('entries');
        $this->post("/t/acme/timesheets/{$sheet->id}/decision", ['decision' => 'approve'])->assertForbidden();

        $this->actingAsMember($mgrUser, $tenant)->get('/t/acme/timesheets/approvals')->assertOk()->assertSee('Eli');
        $this->post("/t/acme/timesheets/{$sheet->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post("/t/acme/timesheets/{$sheet->id}/decision", ['decision' => 'reject', 'note' => 'Split by task'])->assertSessionHasNoErrors();
        Notification::assertSentTo($empUser, RequestDecidedNotification::class);
        $this->actingAsMember($empUser, $tenant)->post('/t/acme/timesheets', ['week' => $week, 'submit' => '1', 'rows' => [['project_id' => $project->id, 'hours' => ['8', '8', '', '', '', '', '']]]])->assertSessionHasNoErrors();
        $this->actingAsMember($mgrUser, $tenant)->post("/t/acme/timesheets/{$sheet->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $sheet->fresh()->status);

        $range = ['from' => $week, 'to' => TimesheetService::weekStart(today())->addDays(6)->toDateString()];
        $this->get('/t/acme/timesheets/report?'.http_build_query($range))->assertOk()->assertSee('16.00');
        $csv = $this->actingAsMember($owner, $tenant)->get('/t/acme/timesheets/report?'.http_build_query($range + ['format' => 'csv']));
        $csv->assertOk();
        $this->assertStringContainsString('CA Client A', $csv->streamedContent());
    }

    public function test_parse_minutes(): void
    {
        $this->assertSame(450, TimesheetService::parseMinutes('7.5'));
        $this->assertSame(450, TimesheetService::parseMinutes('7,5'));
        $this->assertSame(450, TimesheetService::parseMinutes('7:30'));
        $this->assertSame(45, TimesheetService::parseMinutes('45m'));
        $this->assertNull(TimesheetService::parseMinutes(' '));
        $this->assertSame('7:05', TimesheetService::formatMinutes(425));
    }

    public function test_work_data_is_isolated(): void
    {
        [, $tenantA, , , $empUser, , , , $ownerA] = $this->setupTenant('acme');
        $this->actingAsMember($empUser, $tenantA)->post('/t/acme/tasks', ['title' => 'A-only', 'priority' => 'low']);
        $task = $this->asTenant($tenantA, fn () => Task::firstOrFail());
        $project = $this->asTenant($tenantA, fn () => Project::create(['name' => 'A project', 'code' => 'AP']));
        auth()->logout();

        $resultB = $this->provision(['slug' => 'beta']);
        app(ModuleManager::class)->enable($resultB->tenant, ['tasks', 'projects', 'timesheets']);
        $ownerB = $this->owner($resultB);
        $this->actingAsMember($ownerB, $resultB->tenant)->get("/t/beta/tasks/{$task->public_id}")->assertNotFound();
        $this->get("/t/beta/projects/{$project->public_id}")->assertNotFound();
        $this->post('/t/beta/tasks', ['title' => 'x', 'priority' => 'low', 'project_id' => $project->id])->assertSessionHasErrors('project_id');
    }
}
