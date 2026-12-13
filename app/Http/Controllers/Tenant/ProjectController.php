<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TimesheetEntry;
use App\Services\Audit\AuditLogger;
use App\Services\Work\TaskService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Projects: everyone sees projects they manage or belong to; projects.view
 * sees all; projects.manage creates and edits. The project page is a
 * Kanban board of its tasks with logged hours against the budget.
 */
class ProjectController extends Controller
{
    public function __construct(private readonly TaskService $tasks, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    private function canSee(Project $project, Request $request): bool
    {
        if (Gate::allows('projects.view') || Gate::allows('projects.manage')) {
            return true;
        }
        $me = $this->tasks->me($request->user());

        return $me !== null && in_array($project->id, $this->tasks->projectIdsFor($me), true);
    }

    private function canManage(Project $project, Request $request): bool
    {
        $me = $this->tasks->me($request->user());

        return Gate::allows('projects.manage') || ($me && $project->manager_employee_id === $me->id);
    }

    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), Project::STATUSES, true) ? $request->query('status') : 'active';
        $me = $this->tasks->me($request->user());
        $all = Gate::allows('projects.view') || Gate::allows('projects.manage');
        abort_unless($all || $me, 403);

        return view('tenant.projects.index', [
            'projects' => Project::query()->with('manager:id,display_name')->withCount(['members', 'tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')])
                ->when(! $all, fn ($q) => $q->whereIn('id', $this->tasks->projectIdsFor($me) ?: [0]))
                ->where('status', $status)->orderBy('name')->paginate(30)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('tenant.projects.form', ['project' => new Project(['is_billable' => false]), 'employees' => $this->employees()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = Project::create($this->validated($request));
        if ($project->manager_employee_id) {
            ProjectMember::query()->firstOrCreate(['project_id' => $project->id, 'employee_id' => $project->manager_employee_id]);
        }
        $this->audit->log('project.created', $project, new: ['code' => $project->code]);

        return redirect()->route('tenant.projects.show', $project)->with('status', __('projects.saved'));
    }

    public function edit(Request $request, Project $project): View
    {
        abort_unless($this->canManage($project, $request), 403);

        return view('tenant.projects.form', ['project' => $project, 'employees' => $this->employees()]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        abort_unless($this->canManage($project, $request), 403);
        $project->update($this->validated($request, $project));

        return redirect()->route('tenant.projects.show', $project)->with('status', __('projects.saved'));
    }

    public function show(Request $request, Project $project): View
    {
        abort_unless($this->canSee($project, $request), 403);
        $project->load(['manager:id,display_name', 'members:id,public_id,first_name,last_name,display_name,photo_path']);
        $tasks = $project->tasks()->whereNull('parent_task_id')->with('assignee:id,display_name,first_name,last_name,photo_path,public_id')->withCount('subtasks')
            ->orderBy('position')->orderBy('id')->get()->groupBy('status');
        $minutes = (int) TimesheetEntry::query()->where('project_id', $project->id)->whereHas('timesheet', fn ($q) => $q->whereIn('status', ['submitted', 'approved']))->sum('minutes');

        return view('tenant.projects.show', [
            'project' => $project, 'byStatus' => $tasks, 'loggedMinutes' => $minutes,
            'canManage' => $this->canManage($project, $request),
            'canAddTask' => $this->canManage($project, $request) || Gate::allows('tasks.manage') || $project->members->contains('id', $this->tasks->me($request->user())?->id),
            'employees' => $this->canManage($project, $request) ? $this->employees() : [],
            'assignees' => $project->members->pluck('display_name', 'id')->all(),
        ]);
    }

    public function addMember(Request $request, Project $project): RedirectResponse
    {
        abort_unless($this->canManage($project, $request), 403);
        $v = $request->validate(['employee_ids' => ['required', 'array', 'max:200'], 'employee_ids.*' => [Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())]]);
        foreach ($v['employee_ids'] as $id) {
            ProjectMember::query()->firstOrCreate(['project_id' => $project->id, 'employee_id' => (int) $id]);
        }

        return back()->with('status', __('projects.members_updated'));
    }

    public function removeMember(Request $request, Project $project, int $employeeId): RedirectResponse
    {
        abort_unless($this->canManage($project, $request), 403);
        ProjectMember::query()->where('project_id', $project->id)->where('employee_id', $employeeId)->delete();

        return back()->with('status', __('projects.members_updated'));
    }

    private function employees(): array
    {
        return Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all();
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('projects', 'code')->where('tenant_id', $tid)->ignore($project?->id)],
            'client' => ['nullable', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:5000'],
            'manager_employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'budget_hours' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'status' => ['required', Rule::in(Project::STATUSES)],
        ]);
        $v['code'] = strtoupper($v['code']);
        $v['is_billable'] = $request->boolean('is_billable');

        return $v;
    }
}
