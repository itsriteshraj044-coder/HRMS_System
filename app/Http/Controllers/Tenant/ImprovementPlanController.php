<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\ImprovementPlan;
use App\Models\ImprovementPlanCheckin;
use App\Models\ImprovementPlanObjective;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Performance improvement plans: managers (performance.review in scope) or
 * HR (performance.manage) create a plan with objectives and check-ins; the
 * employee sees it once shared and can acknowledge it with comments.
 */
class ImprovementPlanController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    private function canManage(Request $request, int $employeeId): bool
    {
        if ($this->scope->employeeFor($request->user())?->id === $employeeId) {
            return false;
        }

        return Gate::allows('performance.manage') || (Gate::allows('performance.review') && $this->scope->canSeeEmployee($request->user(), 'performance.review', $employeeId));
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $ids = Gate::allows('performance.manage') ? null : (Gate::allows('performance.review') ? $this->scope->visibleEmployeeIds($user, 'performance.review') : []);

        return view('tenant.performance.pips', [
            'plans' => ImprovementPlan::query()->with('employee:id,public_id,display_name', 'owner:id,display_name')
                ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))->when($me, fn ($q) => $q->where('employee_id', '!=', $me->id))
                ->latest()->paginate(25),
            'mine' => $me ? ImprovementPlan::query()->where('employee_id', $me->id)->where('shared_with_employee', true)->latest()->get() : collect(),
            'employees' => (Gate::allows('performance.manage') || Gate::allows('performance.review'))
                ? Employee::query()->current()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->when($me, fn ($q) => $q->whereKeyNot($me->id))->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
            'title' => ['required', 'string', 'max:200'], 'reason' => ['required', 'string', 'max:5000'],
            'start_date' => ['required', 'date'], 'end_date' => ['required', 'date', 'after:start_date'],
        ]);
        abort_unless($this->canManage($request, (int) $v['employee_id']), 403);
        $plan = ImprovementPlan::create($v + ['owner_employee_id' => $this->scope->employeeFor($request->user())?->id, 'created_by_user_id' => $request->user()->id]);
        $this->audit->log('pip.created', $plan);

        return redirect()->route('tenant.performance.pips.show', $plan->id)->with('status', __('performance.pip.saved'));
    }

    public function show(Request $request, int $id): View
    {
        $plan = ImprovementPlan::query()->with(['employee', 'owner:id,display_name', 'objectives', 'checkins' => fn ($q) => $q->latest('checkin_date'), 'checkins.user:id,name'])->findOrFail($id);
        $isSubject = $plan->employee->user_id === $request->user()->id;
        abort_unless(($isSubject && $plan->shared_with_employee) || $this->canManage($request, $plan->employee_id), 404);

        return view('tenant.performance.pip', ['plan' => $plan, 'isSubject' => $isSubject, 'canManage' => ! $isSubject && $this->canManage($request, $plan->employee_id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $plan = ImprovementPlan::query()->with('employee.user')->findOrFail($id);
        abort_unless($this->canManage($request, $plan->employee_id), 403);
        $v = $request->validate([
            'status' => ['required', Rule::in(ImprovementPlan::STATUSES)], 'end_date' => ['required', 'date', 'after:'.$plan->start_date->toDateString()],
            'outcome' => ['nullable', 'required_if:status,succeeded,not_met', 'string', 'max:5000'],
        ]);
        $wasShared = $plan->shared_with_employee;
        $plan->update($v + ['shared_with_employee' => $request->boolean('shared_with_employee')]);
        $this->audit->log('pip.updated', $plan, new: ['status' => $plan->status]);
        if ($plan->shared_with_employee && ! $wasShared) {
            $plan->employee->user?->notify(new InfoNotification('pip_shared', ['title' => $plan->title], route('tenant.performance.pips.show', $plan->id)));
        }

        return back()->with('status', __('performance.pip.saved'));
    }

    public function addObjective(Request $request, int $id): RedirectResponse
    {
        $plan = ImprovementPlan::query()->findOrFail($id);
        abort_unless($this->canManage($request, $plan->employee_id) && $plan->isOpen(), 403);
        $v = $request->validate(['objective' => ['required', 'string', 'max:255'], 'success_criteria' => ['nullable', 'string', 'max:2000'], 'due_date' => ['nullable', 'date']]);
        ImprovementPlanObjective::create($v + ['improvement_plan_id' => $plan->id]);

        return back()->with('status', __('performance.pip.saved'));
    }

    public function updateObjective(Request $request, int $id, int $objectiveId): RedirectResponse
    {
        $plan = ImprovementPlan::query()->findOrFail($id);
        abort_unless($this->canManage($request, $plan->employee_id), 403);
        $v = $request->validate(['status' => ['required', Rule::in(['open', 'met', 'not_met'])]]);
        ImprovementPlanObjective::query()->where('improvement_plan_id', $plan->id)->findOrFail($objectiveId)->update($v);

        return back()->with('status', __('performance.pip.saved'));
    }

    public function checkin(Request $request, int $id): RedirectResponse
    {
        $plan = ImprovementPlan::query()->findOrFail($id);
        abort_unless($this->canManage($request, $plan->employee_id) && $plan->isOpen(), 403);
        $v = $request->validate(['checkin_date' => ['required', 'date', 'before_or_equal:today'], 'notes' => ['required', 'string', 'max:3000']]);
        ImprovementPlanCheckin::create($v + ['improvement_plan_id' => $plan->id, 'user_id' => $request->user()->id]);

        return back()->with('status', __('performance.pip.saved'));
    }

    public function acknowledge(Request $request, int $id): RedirectResponse
    {
        $plan = ImprovementPlan::query()->with('employee')->findOrFail($id);
        abort_unless($plan->employee->user_id === $request->user()->id && $plan->shared_with_employee, 404);
        $v = $request->validate(['employee_comments' => ['nullable', 'string', 'max:5000']]);
        $plan->forceFill(['employee_acknowledged_at' => $plan->employee_acknowledged_at ?? now(), 'employee_comments' => $v['employee_comments'] ?? $plan->employee_comments])->save();

        return back()->with('status', __('performance.pip.acknowledged'));
    }
}
