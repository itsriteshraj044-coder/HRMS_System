<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\HeadcountPlan;
use App\Models\JobOpening;
use App\Models\JobRequisition;
use App\Models\PerformanceReview;
use App\Models\SuccessionPlan;
use App\Models\Successor;
use App\Services\Audit\AuditLogger;
use App\Services\Modules\ModuleManager;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Succession planning (critical roles, successors, readiness) and headcount planning (plan vs actual). */
class PlanningController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    // ---- Succession ----

    public function succession(): View
    {
        $plans = SuccessionPlan::query()->with(['incumbent:id,public_id,display_name,photo_path,first_name,last_name', 'designation:id,name', 'successors.employee:id,public_id,display_name,photo_path,first_name,last_name'])
            ->orderByRaw("case risk_of_loss when 'high' then 0 when 'medium' then 1 else 2 end")->orderBy('role_title')->get();
        $employeeIds = $plans->flatMap(fn ($p) => $p->successors->pluck('employee_id'))->unique();
        $lastRatings = app(ModuleManager::class)->isUsable('performance')
            ? PerformanceReview::query()->whereIn('employee_id', $employeeIds)->whereNotNull('manager_rating')->latest('manager_submitted_at')->get()->unique('employee_id')->pluck('manager_rating', 'employee_id')
            : collect();

        return view('tenant.planning.succession', [
            'plans' => $plans, 'ratings' => $lastRatings, 'manage' => Gate::allows('succession.manage'),
            'employees' => Gate::allows('succession.manage') ? Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
            'designations' => Designation::query()->orderBy('name')->pluck('name', 'id')->all(),
            'uncovered' => $plans->filter(fn ($p) => $p->successors->where('readiness', 'ready_now')->isEmpty())->count(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $plan = SuccessionPlan::create($this->validatedPlan($request));
        app(AuditLogger::class)->log('succession.plan_created', $plan, new: ['role' => $plan->role_title]);

        return back()->with('status', __('planning.saved'));
    }

    public function updatePlan(Request $request, int $id): RedirectResponse
    {
        SuccessionPlan::query()->findOrFail($id)->update($this->validatedPlan($request));

        return back()->with('status', __('planning.saved'));
    }

    public function destroyPlan(int $id): RedirectResponse
    {
        SuccessionPlan::query()->findOrFail($id)->delete();

        return back()->with('status', __('planning.deleted'));
    }

    public function addSuccessor(Request $request, int $id): RedirectResponse
    {
        $plan = SuccessionPlan::query()->findOrFail($id);
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id()), Rule::notIn(array_filter([$plan->incumbent_employee_id]))],
            'readiness' => ['required', Rule::in(Successor::READINESS)], 'development_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        Successor::query()->updateOrCreate(['succession_plan_id' => $plan->id, 'employee_id' => $v['employee_id']], ['readiness' => $v['readiness'], 'development_notes' => $v['development_notes'] ?? null]);

        return back()->with('status', __('planning.saved'));
    }

    public function removeSuccessor(int $id, int $successorId): RedirectResponse
    {
        Successor::query()->where('succession_plan_id', $id)->findOrFail($successorId)->delete();

        return back()->with('status', __('planning.saved'));
    }

    private function validatedPlan(Request $request): array
    {
        $tid = $this->context->id();

        return $request->validate([
            'role_title' => ['required', 'string', 'max:150'], 'designation_id' => ['nullable', Rule::exists('designations', 'id')->where('tenant_id', $tid)],
            'incumbent_employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'risk_of_loss' => ['required', Rule::in(['low', 'medium', 'high'])], 'impact' => ['required', Rule::in(['low', 'medium', 'high'])],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);
    }

    // ---- Workforce planning ----

    public function workforce(Request $request): View
    {
        $periods = HeadcountPlan::query()->distinct()->orderByDesc('period')->pluck('period');
        $period = $request->query('period') && $periods->contains($request->query('period')) ? $request->query('period') : $periods->first();
        $plans = $period ? HeadcountPlan::query()->with('department:id,name')->where('period', $period)->get() : collect();
        $actual = Employee::query()->current()->selectRaw('department_id, count(*) as c')->groupBy('department_id')->pluck('c', 'department_id');
        $recruiting = app(ModuleManager::class)->isUsable('recruitment');
        $openings = $recruiting ? JobOpening::query()->where('status', 'open')->selectRaw('department_id, sum(openings) as c')->groupBy('department_id')->pluck('c', 'department_id') : collect();
        $reqs = $recruiting ? JobRequisition::query()->whereIn('status', ['pending', 'approved'])->selectRaw('department_id, sum(openings) as c')->groupBy('department_id')->pluck('c', 'department_id') : collect();

        // A plan without a department is company-wide and compares against totals.
        $pick = fn ($set, $dept) => (int) ($dept === null ? $set->sum() : ($set[$dept] ?? 0));
        $rows = $plans->map(fn ($p) => [
            'plan' => $p, 'actual' => $pick($actual, $p->department_id),
            'openings' => $pick($openings, $p->department_id), 'requisitions' => $pick($reqs, $p->department_id),
        ]);

        return view('tenant.planning.workforce', [
            'rows' => $rows, 'period' => $period, 'periods' => $periods, 'manage' => Gate::allows('workforce_planning.manage'), 'recruiting' => $recruiting,
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id')->all(), 'currency' => $this->context->get()->currency,
        ]);
    }

    public function storeHeadcount(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'period' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 _-]+$/'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('tenant_id', $tid)],
            'planned_headcount' => ['required', 'integer', 'min:0', 'max:1000000'],
            'currency' => ['nullable', 'required_with:budget', 'string', 'size:3', 'alpha'], 'budget' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,3})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $cur = isset($v['currency']) ? strtoupper($v['currency']) : null;
        HeadcountPlan::query()->updateOrCreate(['period' => $v['period'], 'department_id' => $v['department_id'] ?? null], [
            'planned_headcount' => $v['planned_headcount'], 'currency' => $cur,
            'budget_minor' => $cur && ($v['budget'] ?? '') !== '' ? Money::toMinor($v['budget'], $cur) : null, 'notes' => $v['notes'] ?? null,
        ]);

        return redirect()->route('tenant.workforce.index', ['period' => $v['period']])->with('status', __('planning.saved'));
    }

    public function destroyHeadcount(int $id): RedirectResponse
    {
        HeadcountPlan::query()->findOrFail($id)->delete();

        return back()->with('status', __('planning.deleted'));
    }
}
