<?php

namespace App\Services\Work;

use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Task visibility and editing rules.
 *
 * - See a task: assignee, creator, project manager/member, or tasks.view over the assignee.
 * - Edit/delete: creator, project manager, or tasks.manage over the assignee.
 * - Change status: anyone who can edit, plus the assignee.
 * - Assign: to yourself, a project member, or anyone in your tasks.manage scope.
 */
class TaskService
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context) {}

    public function me(User $user): ?Employee
    {
        return $this->scope->employeeFor($user);
    }

    /** Restrict a task query to what the user can see. */
    public function visible(Builder $query, User $user): Builder
    {
        $ids = Gate::forUser($user)->allows('tasks.view') ? $this->scope->visibleEmployeeIds($user, 'tasks.view') : [];
        if ($ids === null) {
            return $query;
        }
        $me = $this->me($user);
        $projectIds = $me ? $this->projectIdsFor($me) : [];

        return $query->where(function ($q) use ($ids, $user, $projectIds) {
            $q->whereIn('assignee_employee_id', $ids ?: [0])->orWhere('created_by_user_id', $user->id);
            if ($projectIds) {
                $q->orWhereIn('project_id', $projectIds);
            }
        });
    }

    /** @return list<int> projects the employee manages or belongs to */
    public function projectIdsFor(Employee $me): array
    {
        return Project::query()->where(fn ($q) => $q->where('manager_employee_id', $me->id)->orWhereHas('members', fn ($m) => $m->where('employees.id', $me->id)))
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    public function canSee(Task $task, User $user): bool
    {
        return $this->visible(Task::query()->whereKey($task->id), $user)->exists();
    }

    public function canEdit(Task $task, User $user): bool
    {
        if ($task->created_by_user_id === $user->id) {
            return true;
        }
        $me = $this->me($user);
        if ($me && $task->project && $task->project->manager_employee_id === $me->id) {
            return true;
        }
        if (Gate::forUser($user)->allows('projects.manage') && $task->project_id) {
            return true;
        }

        return Gate::forUser($user)->allows('tasks.manage') && $task->assignee_employee_id !== null
            && $this->scope->canSeeEmployee($user, 'tasks.manage', $task->assignee_employee_id);
    }

    public function canChangeStatus(Task $task, User $user): bool
    {
        $me = $this->me($user);

        return ($me && $task->assignee_employee_id === $me->id) || $this->canEdit($task, $user);
    }

    public function assertCanAssign(User $user, ?int $assigneeId, ?Project $project): void
    {
        if ($assigneeId === null) {
            return;
        }
        $me = $this->me($user);
        if ($me && $me->id === $assigneeId) {
            return;
        }
        if ($project && ($project->members()->where('employees.id', $assigneeId)->exists() || $project->manager_employee_id === $assigneeId)) {
            if (Gate::forUser($user)->allows('projects.manage') || ($me && $project->manager_employee_id === $me->id) || Gate::forUser($user)->allows('tasks.manage')) {
                return;
            }
        }
        if (Gate::forUser($user)->allows('tasks.manage') && $this->scope->canSeeEmployee($user, 'tasks.manage', $assigneeId)) {
            return;
        }
        throw ValidationException::withMessages(['assignee_employee_id' => __('tasks.errors.cannot_assign')]);
    }

    public function notifyAssignee(Task $task, User $actor): void
    {
        $assignee = $task->assignee()->with('user')->first();
        if ($assignee?->user && $assignee->user->id !== $actor->id) {
            $assignee->user->notify(new InfoNotification('task_assigned', ['task' => $task->title, 'by' => $actor->name, 'due' => $task->due_on?->toFormattedDateString() ?? '—'],
                route('tenant.tasks.show', ['tenant' => $this->context->get()->slug, 'task' => $task->public_id])));
        }
    }

    public function setStatus(Task $task, string $status): void
    {
        $task->forceFill(['status' => $status, 'completed_at' => $status === 'done' ? ($task->completed_at ?? now()) : null])->save();
    }
}
