<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Services\Audit\AuditLogger;
use App\Services\Workflow\WorkflowService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkflowController extends Controller
{
    public function __construct(private readonly WorkflowService $workflows, private readonly TenantContext $context) {}

    // ---- Definitions (workflows.manage) ----

    public function index(): View
    {
        $workflows = Workflow::query()->withCount(['steps', 'instances as pending_count' => fn ($q) => $q->where('status', 'pending')])->orderBy('name')->get();

        return view('tenant.workflows.index', ['workflows' => $workflows, 'bindings' => app(\App\Services\Workflow\WorkflowBindings::class)->all(),
            'options' => $workflows->where('is_active', true)->pluck('name', 'id')->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000']]);
        $w = Workflow::create($v);
        app(AuditLogger::class)->log('workflow.created', $w, new: ['name' => $w->name]);

        return redirect()->route('tenant.workflows.edit', $w->id)->with('status', __('workflows.saved'));
    }

    public function edit(int $id): View
    {
        $tenantId = $this->context->id();

        return view('tenant.workflows.edit', [
            'workflow' => Workflow::query()->findOrFail($id),
            'steps' => WorkflowStep::query()->with('approverUser:id,name')->where('workflow_id', $id)->orderBy('position')->get(),
            'roles' => Role::query()->where('tenant_id', $tenantId)->where('guard', 'tenant')->orderBy('name')->pluck('name', 'key')->all(),
            'users' => User::query()->whereIn('id', TenantMembership::query()->where('status', 'active')->pluck('user_id'))->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000']]);
        Workflow::query()->findOrFail($id)->update($v + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('workflows.saved'));
    }

    public function addStep(Request $request, int $id): RedirectResponse
    {
        $w = Workflow::query()->findOrFail($id);
        $roleRule = Rule::exists('roles', 'key')->where('tenant_id', $this->context->id())->where('guard', 'tenant');
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'approver_type' => ['required', Rule::in(WorkflowStep::APPROVER_TYPES)],
            'approver_role_key' => ['nullable', 'required_if:approver_type,role', $roleRule],
            'approver_user_id' => ['nullable', 'required_if:approver_type,user', Rule::exists('tenant_memberships', 'user_id')->where('tenant_id', $this->context->id())->where('status', 'active')],
            'condition_field' => ['nullable', 'string', 'max:40', 'regex:/^[a-z_]+$/'], 'condition_operator' => ['nullable', 'required_with:condition_field', Rule::in(WorkflowStep::OPERATORS)],
            'condition_value' => ['nullable', 'required_with:condition_field', 'string', 'max:100'],
            'escalate_after_hours' => ['nullable', 'integer', 'between:1,720'], 'escalate_to_role_key' => ['nullable', $roleRule],
        ]);
        $max = (int) WorkflowStep::query()->where('workflow_id', $w->id)->max('position');
        WorkflowStep::create([
            // "Parallel" joins the last group: all steps sharing a position must approve.
            'workflow_id' => $w->id, 'position' => $request->boolean('parallel') && $max > 0 ? $max : $max + 1, 'name' => $v['name'], 'approver_type' => $v['approver_type'],
            'approver_role_key' => $v['approver_type'] === 'role' ? $v['approver_role_key'] : null, 'approver_user_id' => $v['approver_type'] === 'user' ? $v['approver_user_id'] : null,
            'condition' => ! empty($v['condition_field']) ? ['field' => $v['condition_field'], 'operator' => $v['condition_operator'], 'value' => $v['condition_value']] : null,
            'escalate_after_hours' => $v['escalate_after_hours'] ?? null, 'escalate_to_role_key' => ! empty($v['escalate_after_hours']) ? ($v['escalate_to_role_key'] ?? null) : null,
        ]);

        return back()->with('status', __('workflows.saved'));
    }

    public function removeStep(int $id, int $stepId): RedirectResponse
    {
        abort_if(WorkflowInstance::query()->where('workflow_id', $id)->where('status', 'pending')->exists(), 422, __('workflows.errors.in_use'));
        WorkflowStep::query()->where('workflow_id', $id)->findOrFail($stepId)->delete();
        // Renumber groups densely, keeping parallel steps together.
        $rank = WorkflowStep::query()->where('workflow_id', $id)->distinct()->orderBy('position')->pluck('position')->values()->flip();
        foreach (WorkflowStep::query()->where('workflow_id', $id)->get() as $s) {
            $s->forceFill(['position' => $rank[$s->position] + 1])->save();
        }

        return back()->with('status', __('workflows.saved'));
    }

    public function saveBindings(Request $request): RedirectResponse
    {
        $exists = Rule::exists('workflows', 'id')->where('tenant_id', $this->context->id())->where('is_active', true);
        $v = $request->validate(['leave' => ['nullable', 'integer', $exists], 'expense' => ['nullable', 'integer', $exists]]);
        app(\App\Services\Workflow\WorkflowBindings::class)->save(['leave' => $v['leave'] ?? null, 'expense' => $v['expense'] ?? null]);
        app(AuditLogger::class)->log('workflow.bindings_saved', null, new: $v);

        return back()->with('status', __('workflows.saved'));
    }

    // ---- Delegation (any member: hand approvals to a colleague while away) ----

    public function storeDelegation(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'delegate_user_id' => ['required', 'integer', Rule::notIn([$request->user()->id]), Rule::exists('tenant_memberships', 'user_id')->where('tenant_id', $this->context->id())->where('status', 'active')],
            'starts_on' => ['required', 'date', 'after_or_equal:today'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on', 'before:+1 year'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $d = \App\Models\ApprovalDelegation::create($v + ['user_id' => $request->user()->id]);
        app(AuditLogger::class)->log('workflow.delegated', $d, new: ['to' => (int) $v['delegate_user_id'], 'from' => $v['starts_on'], 'until' => $v['ends_on']]);

        return back()->with('status', __('workflows.delegation.saved'));
    }

    public function destroyDelegation(Request $request, int $id): RedirectResponse
    {
        \App\Models\ApprovalDelegation::query()->where('user_id', $request->user()->id)->findOrFail($id)->delete();

        return back()->with('status', __('workflows.delegation.removed'));
    }

    // ---- Approvals ----

    public function inbox(Request $request): View
    {
        return view('tenant.workflows.inbox', [
            'pending' => $this->workflows->inbox($request->user()),
            'mine' => WorkflowInstance::query()->with('workflow:id,name')->where('requester_user_id', $request->user()->id)->latest()->limit(30)->get(),
            'delegations' => \App\Models\ApprovalDelegation::query()->with('delegate:id,name')->where('user_id', $request->user()->id)->whereDate('ends_on', '>=', today())->orderBy('starts_on')->get(),
            'colleagues' => User::query()->whereIn('id', TenantMembership::query()->where('status', 'active')->where('user_id', '!=', $request->user()->id)->pluck('user_id'))->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $instance = WorkflowInstance::query()->with(['workflow', 'employee', 'requester:id,name', 'actions.user:id,name', 'actions.onBehalfOf:id,name'])->findOrFail($id);
        $user = $request->user();
        $canAct = $this->workflows->canAct($instance, $user);
        $involved = $instance->requester_user_id === $user->id || $canAct || $instance->actions->contains('user_id', $user->id) || $instance->actions->contains('on_behalf_of_user_id', $user->id) || Gate::allows('workflows.manage');
        abort_unless($involved, 404);

        return view('tenant.workflows.show', [
            'instance' => $instance, 'canAct' => $canAct, 'steps' => $this->workflows->steps($instance),
            'approvers' => $instance->status === 'pending' ? $this->workflows->approvers($instance) : collect(),
            'subjectUrl' => $this->workflows->url($instance),
        ]);
    }

    public function act(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'comment' => ['nullable', 'required_if:decision,reject', 'string', 'max:1000']]);
        $this->workflows->act(WorkflowInstance::query()->findOrFail($id), $request->user(), $v['decision'] === 'approve', $v['comment'] ?? null);

        return redirect()->route('tenant.workflows.inbox')->with('status', __('workflows.acted'));
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $instance = WorkflowInstance::query()->findOrFail($id);
        $this->workflows->cancel($instance, $request->user());
        // Withdrawing the approval also withdraws the request it belongs to.
        match ($instance->subject_type) {
            'form_submission' => \App\Models\FormSubmission::query()->whereKey($instance->subject_id)->update(['status' => 'withdrawn']),
            'hr_letter' => \App\Models\HrLetter::query()->whereKey($instance->subject_id)->where('status', 'pending_approval')->update(['status' => 'rejected', 'decision_note' => __('workflows.withdrawn')]),
            'leave_request' => \App\Models\LeaveRequest::query()->whereKey($instance->subject_id)->where('status', 'pending')->update(['status' => 'cancelled', 'decided_at' => now(), 'decided_by_user_id' => $request->user()->id]),
            'expense_claim' => \App\Models\ExpenseClaim::query()->whereKey($instance->subject_id)->where('status', 'submitted')->update(['status' => 'cancelled']),
            default => null,
        };

        return back()->with('status', __('workflows.cancelled'));
    }
}
