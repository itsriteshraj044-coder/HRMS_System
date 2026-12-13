<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\Employee;
use App\Models\EmployeeChecklist;
use App\Models\EmployeeChecklistTask;
use App\Models\ExitInterview;
use App\Models\FinalSettlement;
use App\Models\Resignation;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Talent\ChecklistService;
use App\Services\Talent\OffboardingService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Onboarding/offboarding checklists, resignations, exit interviews, settlements. */
class LifecycleController extends Controller
{
    public function __construct(
        private readonly ChecklistService $checklists,
        private readonly OffboardingService $offboarding,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    /** Self-service: my checklist tasks, tasks for my reports, my resignation. */
    public function my(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $teamIds = Gate::allows('onboarding.tasks') ? array_values(array_diff($this->scope->visibleEmployeeIds($user, 'onboarding.tasks') ?? [], [$me?->id])) : [];

        return view('tenant.lifecycle.my', [
            'me' => $me,
            'myTasks' => $me ? EmployeeChecklistTask::query()->with('checklist')->where('assignee', 'employee')->whereHas('checklist', fn ($q) => $q->where('employee_id', $me->id))->orderBy('due_date')->get() : collect(),
            'teamTasks' => $teamIds ? EmployeeChecklistTask::query()->with('checklist.employee:id,display_name')->where('assignee', 'manager')->whereNull('completed_at')
                ->whereHas('checklist', fn ($q) => $q->whereIn('employee_id', $teamIds))->orderBy('due_date')->get() : collect(),
            'resignations' => $me ? Resignation::query()->where('employee_id', $me->id)->latest()->get() : collect(),
            'canResign' => $me && Gate::allows('offboarding.resign') && in_array($me->status, ['probation', 'active'], true),
        ]);
    }

    public function toggleTask(Request $request, int $id): RedirectResponse
    {
        $task = EmployeeChecklistTask::query()->with('checklist.employee')->findOrFail($id);
        $this->checklists->toggle($task, $request->user(), $request->input('notes'));

        return back()->with('status', __('lifecycle.task_updated'));
    }

    public function checklists(Request $request, string $type): View
    {
        abort_unless(in_array($type, ChecklistTemplate::TYPES, true), 404);
        $status = $request->query('status') === 'completed' ? 'completed' : 'in_progress';

        return view('tenant.lifecycle.checklists', [
            'type' => $type, 'status' => $status,
            'checklists' => EmployeeChecklist::query()->with('employee:id,public_id,first_name,last_name,display_name,photo_path')->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->whereNotNull('completed_at')])
                ->where('type', $type)->where('status', $status)->latest()->paginate(20)->withQueryString(),
            'templates' => ChecklistTemplate::query()->where('type', $type)->withCount('items')->get(),
            'employees' => Employee::query()->when($type === 'onboarding', fn ($q) => $q->current(), fn ($q) => $q->whereIn('status', ['notice', 'probation', 'active']))->orderBy('display_name')->pluck('display_name', 'id'),
        ]);
    }

    public function showChecklist(int $id): View
    {
        $checklist = EmployeeChecklist::query()->with(['employee', 'tasks.completedBy:id,name'])->findOrFail($id);
        $this->guardType($checklist->type, 'view');

        return view('tenant.lifecycle.checklist', ['checklist' => $checklist]);
    }

    public function startChecklist(Request $request, string $type): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'checklist_template_id' => ['nullable', Rule::exists('checklist_templates', 'id')->where('tenant_id', $tid)->where('type', $type)],
            'reference_date' => ['nullable', 'date'],
        ]);
        $checklist = $this->checklists->start(Employee::query()->findOrFail($v['employee_id']), $type,
            ! empty($v['checklist_template_id']) ? ChecklistTemplate::query()->find($v['checklist_template_id']) : null, $v['reference_date'] ?? null);

        return redirect()->route('tenant.lifecycle.checklist', $checklist->id)->with('status', __('lifecycle.checklist_started'));
    }

    public function addTask(Request $request, int $id): RedirectResponse
    {
        $checklist = EmployeeChecklist::query()->findOrFail($id);
        $this->guardType($checklist->type, 'manage');
        $v = $request->validate(['title' => ['required', 'string', 'max:200'], 'assignee' => ['required', Rule::in(ChecklistTemplate::ASSIGNEES)], 'due_date' => ['nullable', 'date']]);
        EmployeeChecklistTask::create($v + ['employee_checklist_id' => $checklist->id, 'sort_order' => 999]);
        $checklist->forceFill(['status' => 'in_progress', 'completed_at' => null])->save();

        return back()->with('status', __('lifecycle.task_added'));
    }

    /** Generic checklist routes serve both lifecycle types: enforce that type's module and permission. */
    private function guardType(string $type, string $ability): void
    {
        abort_unless(app(\App\Services\Modules\ModuleManager::class)->isUsable($type), 404);
        abort_unless(Gate::allows($type.'.'.$ability), 403);
    }

    // ---- Templates ----

    public function templates(string $type): View
    {
        abort_unless(in_array($type, ChecklistTemplate::TYPES, true), 404);

        return view('tenant.lifecycle.templates', ['type' => $type, 'templates' => ChecklistTemplate::query()->with(['items' => fn ($q) => $q->orderBy('sort_order')])->where('type', $type)->get()]);
    }

    public function storeTemplate(Request $request, string $type): RedirectResponse
    {
        abort_unless(in_array($type, ChecklistTemplate::TYPES, true), 404);
        $v = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $t = ChecklistTemplate::create(['type' => $type, 'name' => $v['name'], 'is_default' => ! ChecklistTemplate::query()->where('type', $type)->exists() || $request->boolean('is_default')]);
        if ($t->is_default) {
            ChecklistTemplate::query()->where('type', $type)->whereKeyNot($t->id)->update(['is_default' => false]);
        }
        app(AuditLogger::class)->log('checklist_template.created', $t, new: ['name' => $t->name]);

        return back()->with('status', __('lifecycle.template_saved'));
    }

    public function storeTemplateItem(Request $request, int $templateId): RedirectResponse
    {
        $template = ChecklistTemplate::query()->findOrFail($templateId);
        $this->guardType($template->type, 'manage');
        $v = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'description' => ['nullable', 'string', 'max:1000'],
            'assignee' => ['required', Rule::in(ChecklistTemplate::ASSIGNEES)], 'due_offset_days' => ['required', 'integer', 'between:-365,365'],
        ]);
        ChecklistTemplateItem::create($v + ['checklist_template_id' => $template->id, 'sort_order' => $template->items()->count()]);

        return back()->with('status', __('lifecycle.template_saved'));
    }

    public function destroyTemplateItem(int $templateId, int $id): RedirectResponse
    {
        $template = ChecklistTemplate::query()->findOrFail($templateId);
        $this->guardType($template->type, 'manage');
        ChecklistTemplateItem::query()->where('checklist_template_id', $template->id)->findOrFail($id)->delete();

        return back()->with('status', __('lifecycle.template_saved'));
    }

    // ---- Resignations ----

    public function resign(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404);
        $v = $request->validate(['requested_last_day' => ['required', 'date', 'after_or_equal:today'], 'reason' => ['required', 'string', 'max:2000']]);
        $this->offboarding->resign($me, $v['requested_last_day'], $v['reason']);

        return back()->with('status', __('lifecycle.resignation_sent'));
    }

    public function withdrawResignation(Request $request, int $id): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404);
        $this->offboarding->withdraw(Resignation::query()->where('employee_id', $me->id)->findOrFail($id));

        return back()->with('status', __('lifecycle.resignation_withdrawn'));
    }

    public function resignations(Request $request): View
    {
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'offboarding.view');

        return view('tenant.lifecycle.resignations', [
            'resignations' => Resignation::query()->with('employee')->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))->latest()->paginate(25),
        ]);
    }

    public function decideResignation(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['accept', 'reject'])], 'approved_last_day' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->offboarding->decide(Resignation::query()->with('employee')->findOrFail($id), $request->user(), $v['decision'] === 'accept', $v['approved_last_day'] ?? null, $v['note'] ?? null);

        return back()->with('status', __('lifecycle.resignation_decided'));
    }

    // ---- Exit: interview + settlement ----

    public function exit(Request $request, Employee $employee): View
    {
        abort_unless($this->scope->canSeeEmployee($request->user(), 'offboarding.view', $employee), 403);
        $settlement = FinalSettlement::query()->where('employee_id', $employee->id)->latest('id')->first();
        $lastDay = Carbon::parse(($employee->exit_date ?? now())->toDateString());

        return view('tenant.lifecycle.exit', [
            'employee' => $employee,
            'interview' => ExitInterview::query()->where('employee_id', $employee->id)->latest('id')->first(),
            'settlement' => $settlement,
            'prefill' => $settlement ? $settlement->items : $this->offboarding->prefill($employee, $lastDay),
            'lastDay' => $settlement?->last_working_day ?? $lastDay,
            'currency' => $settlement?->currency ?? $this->context->get()->currency,
        ]);
    }

    public function saveInterview(Request $request, Employee $employee): RedirectResponse
    {
        $v = $request->validate([
            'conducted_on' => ['required', 'date'], 'primary_reason' => ['required', Rule::in(ExitInterview::REASONS)],
            'would_rejoin' => ['nullable', 'boolean'], 'ratings' => ['nullable', 'array'], 'ratings.*' => ['nullable', 'integer', 'between:1,5'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ]);
        $v['ratings'] = array_filter($v['ratings'] ?? [], fn ($r) => $r !== null && $r !== '');
        ExitInterview::create(['would_rejoin' => $request->filled('would_rejoin') ? $request->boolean('would_rejoin') : null, 'employee_id' => $employee->id, 'interviewer_user_id' => $request->user()->id] + $v);
        app(AuditLogger::class)->log('exit_interview.recorded', $employee);

        return back()->with('status', __('lifecycle.interview_saved'));
    }

    public function saveSettlement(Request $request, Employee $employee): RedirectResponse
    {
        $v = $request->validate([
            'last_working_day' => ['required', 'date'], 'currency' => ['required', 'string', 'size:3', 'alpha'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.label' => ['required', 'string', 'max:200'], 'items.*.type' => ['required', Rule::in(['earning', 'deduction'])],
            'items.*.amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $cur = strtoupper($v['currency']);
        $items = array_map(fn ($i) => ['label' => $i['label'], 'type' => $i['type'], 'amount_minor' => Money::toMinor($i['amount'], $cur)], array_values($v['items']));
        $existing = FinalSettlement::query()->where('employee_id', $employee->id)->where('status', 'draft')->latest('id')->first();
        $this->offboarding->saveSettlement($employee, $v['last_working_day'], $cur, $items, $v['notes'] ?? null, $existing);

        return back()->with('status', __('lifecycle.settlement.saved'));
    }

    public function settlementAction(Request $request, int $id): RedirectResponse
    {
        $s = FinalSettlement::query()->findOrFail($id);
        $v = $request->validate(['action' => ['required', Rule::in(['approve', 'paid'])]]);
        $v['action'] === 'approve' ? $this->offboarding->approveSettlement($s, $request->user()) : $this->offboarding->paySettlement($s);

        return back()->with('status', __('lifecycle.settlement.'.$v['action']));
    }
}
