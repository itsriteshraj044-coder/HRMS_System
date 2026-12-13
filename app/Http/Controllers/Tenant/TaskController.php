<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Services\Access\RecordScope;
use App\Services\Modules\ModuleManager;
use App\Services\Work\TaskService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    /** My tasks, or a teammate's / everything visible (filters). */
    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->tasks->me($user);
        $view = in_array($request->query('view'), ['mine', 'created', 'team'], true) ? $request->query('view') : 'mine';
        $status = in_array($request->query('status'), Task::STATUSES, true) ? $request->query('status') : null;

        $q = $this->tasks->visible(Task::query(), $user)->with(['assignee:id,display_name', 'project:id,public_id,name,code'])->whereNull('parent_task_id');
        match ($view) {
            'mine' => $q->where('assignee_employee_id', $me?->id ?? 0),
            'created' => $q->where('created_by_user_id', $user->id),
            default => null,
        };
        $q->when($status, fn ($w, $s) => $w->where('status', $s), fn ($w) => $w->where('status', '!=', 'done'));

        $assignable = Employee::query()->current()->orderBy('display_name');
        if (! Gate::allows('tasks.manage')) {
            $assignable->whereKey($me?->id ?? 0);
        } else {
            $ids = $this->scope->visibleEmployeeIds($user, 'tasks.manage');
            if ($ids !== null) {
                $assignable->whereIn('id', $ids ?: [0]);
            }
        }

        return view('tenant.tasks.index', [
            'tasks' => $q->orderByRaw('due_on is null')->orderBy('due_on')->orderByDesc('id')->paginate(30)->withQueryString(),
            'view' => $view, 'status' => $status, 'me' => $me,
            'assignable' => $assignable->pluck('display_name', 'id')->all(),
            'projects' => app(ModuleManager::class)->isUsable('projects') && $me ? Project::query()->whereIn('id', $this->tasks->projectIdsFor($me))->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'],
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('tenant_id', $tid)],
            'parent_task_id' => ['nullable', Rule::exists('tasks', 'id')->where('tenant_id', $tid)],
            'assignee_employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'priority' => ['required', Rule::in(Task::PRIORITIES)], 'due_on' => ['nullable', 'date'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);
        $user = $request->user();
        $parent = ! empty($v['parent_task_id']) ? Task::query()->findOrFail($v['parent_task_id']) : null;
        if ($parent) {
            abort_unless($this->tasks->canChangeStatus($parent, $user), 403);
            $v['project_id'] = $parent->project_id;
        }
        $project = ! empty($v['project_id']) ? Project::query()->findOrFail($v['project_id']) : null;
        if ($project) {
            $me = $this->tasks->me($user);
            abort_unless(Gate::allows('projects.manage') || Gate::allows('tasks.manage') || ($me && in_array($project->id, $this->tasks->projectIdsFor($me), true)), 403);
        }
        $assignee = isset($v['assignee_employee_id']) ? (int) $v['assignee_employee_id'] : ($project ? null : $this->tasks->me($user)?->id);
        $this->tasks->assertCanAssign($user, $assignee, $project);

        $task = Task::create([
            'title' => $v['title'], 'description' => $v['description'] ?? null, 'project_id' => $project?->id, 'parent_task_id' => $parent?->id,
            'assignee_employee_id' => $assignee, 'priority' => $v['priority'], 'due_on' => $v['due_on'] ?? null,
            'estimate_minutes' => isset($v['estimate_hours']) ? (int) round($v['estimate_hours'] * 60) : null,
            'created_by_user_id' => $user->id,
        ]);
        $this->tasks->notifyAssignee($task, $user);

        return back()->with('status', __('tasks.created'));
    }

    public function show(Request $request, Task $task): View
    {
        abort_unless($this->tasks->canSee($task, $request->user()), 403);
        $task->load(['assignee', 'project', 'parent:id,public_id,title', 'createdBy:id,name', 'comments.user:id,name', 'subtasks.assignee:id,display_name']);
        $canEdit = $this->tasks->canEdit($task, $request->user());

        return view('tenant.tasks.show', [
            'task' => $task, 'canEdit' => $canEdit, 'canStatus' => $this->tasks->canChangeStatus($task, $request->user()),
            'assignable' => $canEdit ? $this->assignableFor($request, $task->project) : [],
        ]);
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canEdit($task, $request->user()), 403);
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:5000'],
            'assignee_employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
            'priority' => ['required', Rule::in(Task::PRIORITIES)], 'due_on' => ['nullable', 'date'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);
        $newAssignee = isset($v['assignee_employee_id']) ? (int) $v['assignee_employee_id'] : null;
        $changed = $newAssignee !== $task->assignee_employee_id;
        if ($changed) {
            $this->tasks->assertCanAssign($request->user(), $newAssignee, $task->project);
        }
        $task->update([
            'title' => $v['title'], 'description' => $v['description'] ?? null, 'assignee_employee_id' => $newAssignee,
            'priority' => $v['priority'], 'due_on' => $v['due_on'] ?? null,
            'estimate_minutes' => isset($v['estimate_hours']) ? (int) round($v['estimate_hours'] * 60) : null,
        ]);
        if ($changed) {
            $this->tasks->notifyAssignee($task, $request->user());
        }

        return back()->with('status', __('tasks.saved'));
    }

    public function status(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canChangeStatus($task, $request->user()), 403);
        $v = $request->validate(['status' => ['required', Rule::in(Task::STATUSES)]]);
        $this->tasks->setStatus($task, $v['status']);

        return back()->with('status', __('tasks.status_changed'));
    }

    public function comment(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canSee($task, $request->user()), 403);
        $v = $request->validate(['body' => ['required', 'string', 'max:3000']]);
        TaskComment::create(['task_id' => $task->id, 'user_id' => $request->user()->id, 'body' => $v['body']]);

        return back()->with('status', __('tasks.commented'));
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        abort_unless($this->tasks->canEdit($task, $request->user()), 403);
        $project = $task->project;
        $task->delete();

        return $project ? redirect()->route('tenant.projects.show', $project)->with('status', __('tasks.deleted'))
            : redirect()->route('tenant.tasks.index')->with('status', __('tasks.deleted'));
    }

    private function assignableFor(Request $request, ?Project $project): array
    {
        $ids = Gate::allows('tasks.manage') ? $this->scope->visibleEmployeeIds($request->user(), 'tasks.manage') : [];
        $q = Employee::query()->current()->orderBy('display_name');
        $memberIds = $project ? $project->members()->pluck('employees.id')->map(fn ($i) => (int) $i)->all() : [];
        $me = $this->tasks->me($request->user());
        if ($ids !== null) {
            $q->whereIn('id', array_merge($ids, $memberIds, array_filter([$me?->id])) ?: [0]);
        }

        return $q->pluck('display_name', 'id')->all();
    }
}
