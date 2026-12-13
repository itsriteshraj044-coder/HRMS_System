<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\ReviewCycle;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Performance\GoalService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GoalController extends Controller
{
    public function __construct(
        private readonly GoalService $goals,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $canTeam = Gate::allows('goals.view') || Gate::allows('goals.manage');
        $visible = $canTeam ? $this->scope->visibleEmployeeIds($user, Gate::allows('goals.view') ? 'goals.view' : 'goals.manage') : [];
        $employeeId = (int) $request->query('employee');
        if ($employeeId && ! ($visible === null || in_array($employeeId, $visible ?? [], true) || $employeeId === $me?->id)) {
            $employeeId = 0;
        }
        $subject = $employeeId ? Employee::query()->find($employeeId) : $me;
        $goals = $subject ? Goal::query()->with(['cycle:id,name', 'parent:id,title', 'checkIns' => fn ($q) => $q->latest('id')->limit(5), 'checkIns.user:id,name'])
            ->where('employee_id', $subject->id)->orderByRaw("case when status in ('completed','cancelled') then 1 else 0 end")->orderBy('due_on')->get() : collect();

        $teamQuery = Employee::query()->current()->orderBy('display_name');
        if ($visible !== null) {
            $teamQuery->whereIn('id', $visible ?: [0]);
        }

        return view('tenant.goals.index', [
            'subject' => $subject,
            'me' => $me,
            'goals' => $goals,
            'overall' => GoalService::weightedProgress($goals),
            'canManage' => $subject ? $this->goals->canManage($user, $subject) : false,
            'team' => $canTeam ? $teamQuery->pluck('display_name', 'id')->all() : [],
            'cycles' => ReviewCycle::query()->whereIn('status', ['draft', 'active'])->orderByDesc('period_end')->pluck('name', 'id')->all(),
            'parents' => Goal::query()->whereHas('employee', fn ($q) => $q->current())->whereNotIn('status', ['cancelled'])
                ->when($subject, fn ($q) => $q->where('employee_id', '!=', $subject->id))->when($visible !== null, fn ($q) => $q->whereIn('employee_id', array_merge($visible ?? [], array_filter([$me?->reporting_manager_id]))))
                ->orderBy('title')->limit(200)->pluck('title', 'id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $this->validated($request);
        $employee = Employee::query()->findOrFail($v['employee_id']);
        abort_unless($this->goals->canManage($request->user(), $employee), 403);
        $goal = Goal::create($v + ['current_value' => $v['start_value'], 'created_by_user_id' => $request->user()->id]);
        $employee->loadMissing('user');
        if ($employee->user && $employee->user->id !== $request->user()->id) {
            $employee->user->notify(new InfoNotification('goal_set', ['goal' => $goal->title, 'by' => $request->user()->name], route('tenant.goals.index')));
        }

        return redirect()->route('tenant.goals.index', $employee->user_id === $request->user()->id ? [] : ['employee' => $employee->id])->with('status', __('goals.saved'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $goal = Goal::query()->findOrFail($id);
        abort_unless($this->goals->canManage($request->user(), $goal->employee_id), 403);
        $v = $this->validated($request, $goal);
        unset($v['employee_id']);
        $goal->update($v);
        if ($goal->status !== 'cancelled' && $goal->progress() >= 100) {
            $goal->forceFill(['status' => 'completed'])->save();
        }

        return back()->with('status', __('goals.saved'));
    }

    public function checkIn(Request $request, int $id): RedirectResponse
    {
        $goal = Goal::query()->findOrFail($id);
        $v = $request->validate([
            'value' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'status' => ['nullable', Rule::in(['on_track', 'at_risk', 'behind'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->goals->checkIn($goal, $request->user(), (string) $v['value'], $v['status'] ?? null, $v['note'] ?? null);

        return back()->with('status', __('goals.checked_in'));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $goal = Goal::query()->findOrFail($id);
        abort_unless($this->goals->canManage($request->user(), $goal->employee_id), 403);
        $goal->delete();

        return back()->with('status', __('goals.deleted'));
    }

    private function validated(Request $request, ?Goal $goal = null): array
    {
        $tid = $this->context->id();

        $v = $request->validate([
            'employee_id' => [$goal ? 'nullable' : 'required', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:3000'],
            'metric' => ['nullable', 'string', 'max:100'],
            'start_value' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'target_value' => ['required', 'numeric', 'between:-999999999999,999999999999', 'different:start_value'],
            'weight' => ['required', 'integer', 'between:0,100'], 'due_on' => ['nullable', 'date'],
            'review_cycle_id' => ['nullable', Rule::exists('review_cycles', 'id')->where('tenant_id', $tid)],
            'parent_goal_id' => ['nullable', Rule::exists('goals', 'id')->where('tenant_id', $tid), Rule::notIn(array_filter([$goal?->id]))],
            'status' => ['nullable', Rule::in(Goal::STATUSES)],
        ]);
        $v['status'] = ($v['status'] ?? null) ?: ($goal?->status ?? 'not_started');

        return $v;
    }
}
