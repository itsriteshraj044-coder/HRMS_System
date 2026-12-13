<?php

namespace App\Services\Talent;

use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\EmployeeChecklist;
use App\Models\EmployeeChecklistTask;
use App\Models\User;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Onboarding / offboarding checklists instantiated from templates. Task
 * due dates are offsets from the joining (onboarding) or exit date.
 * Who may complete a task: HR (manage), the employee's manager for
 * "manager" tasks, the employee for "employee" tasks.
 */
class ChecklistService
{
    public function __construct(
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    public function start(Employee $employee, string $type, ?ChecklistTemplate $template = null, ?string $referenceDate = null): EmployeeChecklist
    {
        $reference = Carbon::parse($referenceDate ?? ($type === 'offboarding' ? ($employee->exit_date ?? now()) : $employee->date_of_joining));
        if (EmployeeChecklist::query()->where('employee_id', $employee->id)->where('type', $type)->where('status', 'in_progress')->exists()) {
            throw ValidationException::withMessages(['action' => __('lifecycle.errors.checklist_exists')]);
        }

        return DB::transaction(function () use ($employee, $type, $template, $reference) {
            $checklist = EmployeeChecklist::create([
                'employee_id' => $employee->id, 'checklist_template_id' => $template?->id, 'type' => $type,
                'name' => $template?->name ?? __('lifecycle.types.'.$type), 'reference_date' => $reference->toDateString(),
            ]);
            foreach ($template?->items()->orderBy('sort_order')->get() ?? [] as $item) {
                EmployeeChecklistTask::create([
                    'employee_checklist_id' => $checklist->id, 'title' => $item->title, 'description' => $item->description,
                    'assignee' => $item->assignee, 'due_date' => $reference->copy()->addDays($item->due_offset_days)->toDateString(), 'sort_order' => $item->sort_order,
                ]);
            }
            $this->audit->log('checklist.started', $checklist, new: ['type' => $type, 'employee' => $employee->employee_code]);

            return $checklist;
        });
    }

    public function startDefault(Employee $employee, string $type): ?EmployeeChecklist
    {
        $template = ChecklistTemplate::query()->where('type', $type)->orderByDesc('is_default')->orderBy('id')->first();
        if ($template === null) {
            return null;
        }
        try {
            return $this->start($employee, $type, $template);
        } catch (ValidationException) {
            return null;
        }
    }

    public function canComplete(EmployeeChecklistTask $task, User $user): bool
    {
        $employee = $task->checklist->employee;
        $perm = $task->checklist->type === 'onboarding' ? 'onboarding.manage' : 'offboarding.manage';
        if (Gate::forUser($user)->allows($perm)) {
            return true;
        }

        return match ($task->assignee) {
            'employee' => $employee->user_id === $user->id,
            'manager' => $employee->user_id !== $user->id && Gate::forUser($user)->allows('onboarding.tasks') && $this->scope->canSeeEmployee($user, 'onboarding.tasks', $employee),
            default => false,
        };
    }

    public function toggle(EmployeeChecklistTask $task, User $user, ?string $notes = null): void
    {
        abort_unless($this->canComplete($task, $user), 403);
        $done = $task->completed_at === null;
        $task->forceFill(['completed_at' => $done ? now() : null, 'completed_by_user_id' => $done ? $user->id : null, 'notes' => $notes ?? $task->notes])->save();

        $checklist = $task->checklist;
        $open = $checklist->tasks()->whereNull('completed_at')->exists();
        $checklist->forceFill(['status' => $open ? 'in_progress' : 'completed', 'completed_at' => $open ? null : now()])->save();
    }
}
