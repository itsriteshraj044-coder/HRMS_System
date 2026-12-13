<?php

namespace App\Services\Workflow;

use App\Models\ApprovalDelegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\TenantMembership;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowAction;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStep;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Generic multi-step approval engine.
 *
 *  - Steps run in position order. Steps that share a position form a
 *    parallel group: every applicable step in the group needs an approval
 *    before the request moves on; any rejection ends it.
 *  - A step may carry a condition ({field, operator, value}) evaluated
 *    against the instance context (e.g. days, amount, leave_type); steps
 *    whose condition is false are skipped, as are empty groups.
 *  - Approvers resolve dynamically (reporting manager, department head,
 *    a role, a named user). Active approval delegations add the delegate;
 *    the action records whom they acted for.
 *  - A step with an escalation timer adds escalation approvers (a role, or
 *    workspace members holding workflows.manage) once it has waited too long.
 *  - The requester never approves their own request; a step with nobody to
 *    act falls back to members holding workflows.manage.
 */
class WorkflowService
{
    /** @var array<string, Closure(WorkflowInstance, bool): void> */
    private static array $handlers = [];

    /** @var array<string, Closure(WorkflowInstance): string> */
    private static array $urls = [];

    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public static function onComplete(string $subjectAlias, Closure $handler, Closure $url): void
    {
        self::$handlers[$subjectAlias] = $handler;
        self::$urls[$subjectAlias] = $url;
    }

    /** @param array<string, scalar|null> $context values step conditions can test */
    public function start(Workflow $workflow, Model $subject, User $requester, ?Employee $employee, string $summary, array $context = []): WorkflowInstance
    {
        if (! $workflow->is_active) {
            throw ValidationException::withMessages(['workflow' => __('workflows.errors.inactive')]);
        }
        $instance = WorkflowInstance::create([
            'workflow_id' => $workflow->id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'requester_user_id' => $requester->id, 'employee_id' => $employee?->id, 'summary' => mb_substr($summary, 0, 250),
            'context' => $context ?: null,
        ]);
        $this->advance($instance, 1);

        return $instance->fresh();
    }

    public function pendingFor(Model $subject): ?WorkflowInstance
    {
        return WorkflowInstance::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('status', 'pending')->first();
    }

    /** @return Collection<int, WorkflowStep> */
    public function steps(WorkflowInstance $instance): Collection
    {
        return WorkflowStep::query()->where('workflow_id', $instance->workflow_id)->orderBy('position')->orderBy('id')->get();
    }

    public function applies(WorkflowStep $step, WorkflowInstance $instance): bool
    {
        $c = $step->condition;
        if (empty($c['field']) || empty($c['operator'])) {
            return true;
        }
        $actual = ($instance->context ?? [])[$c['field']] ?? null;
        if ($actual === null) {
            return false;
        }
        $expected = $c['value'] ?? null;
        $numeric = is_numeric($actual) && is_numeric($expected);
        $a = $numeric ? (float) $actual : mb_strtolower((string) $actual);
        $b = $numeric ? (float) $expected : mb_strtolower((string) $expected);

        return match ($c['operator']) {
            'gt' => $a > $b, 'gte' => $a >= $b, 'lt' => $a < $b, 'lte' => $a <= $b,
            'eq' => $a == $b, 'neq' => $a != $b,
            default => true,
        };
    }

    /** @return Collection<int, WorkflowStep> applicable steps of the current group not yet approved */
    public function pendingSteps(WorkflowInstance $instance): Collection
    {
        if ($instance->status !== 'pending') {
            return collect();
        }
        $approved = WorkflowAction::query()->where('workflow_instance_id', $instance->id)->where('position', $instance->current_position)
            ->where('decision', 'approved')->pluck('workflow_step_id')->filter()->all();

        return $this->steps($instance)->where('position', $instance->current_position)
            ->filter(fn (WorkflowStep $s) => $this->applies($s, $instance) && ! in_array($s->id, $approved, true))->values();
    }

    /** @return Collection<int, User> the people resolved for the step itself (plus escalation), before delegation */
    private function directApprovers(WorkflowStep $step, WorkflowInstance $instance): Collection
    {
        $users = $this->resolve($step, $instance);
        if ($instance->escalated_at && $step->escalate_after_hours) {
            $users = $users->merge($this->escalationUsers($step, $instance));
        }
        $users = $users->reject(fn (User $u) => $u->id === $instance->requester_user_id)->unique('id')->values();

        return $users->isNotEmpty() ? $users : $this->fallbackApprovers($instance);
    }

    /** @return Collection<int, User> */
    public function stepApprovers(WorkflowStep $step, WorkflowInstance $instance): Collection
    {
        $direct = $this->directApprovers($step, $instance);

        return $direct->merge($this->delegatesOf($direct))->reject(fn (User $u) => $u->id === $instance->requester_user_id)->unique('id')->values();
    }

    /** @return Collection<int, User> approvers for the instance's current group */
    public function approvers(WorkflowInstance $instance): Collection
    {
        return $this->pendingSteps($instance)->flatMap(fn (WorkflowStep $s) => $this->stepApprovers($s, $instance))->unique('id')->values();
    }

    public function canAct(WorkflowInstance $instance, User $user): bool
    {
        return $instance->status === 'pending' && $user->id !== $instance->requester_user_id
            && $this->approvers($instance)->contains('id', $user->id);
    }

    public function act(WorkflowInstance $instance, User $user, bool $approve, ?string $comment): void
    {
        DB::transaction(function () use ($instance, $user, $approve, $comment) {
            $locked = WorkflowInstance::query()->whereKey($instance->id)->lockForUpdate()->first();
            if ($locked->status !== 'pending' || $user->id === $locked->requester_user_id) {
                throw ValidationException::withMessages(['workflow' => __('workflows.errors.not_approver')]);
            }
            // The first pending step in the group this user may act on (directly, or as a delegate).
            $step = null;
            $onBehalf = null;
            foreach ($this->pendingSteps($locked) as $s) {
                $direct = $this->directApprovers($s, $locked);
                if ($direct->contains('id', $user->id)) {
                    $step = $s;
                    break;
                }
                $principal = ApprovalDelegation::query()->active()->where('delegate_user_id', $user->id)->whereIn('user_id', $direct->pluck('id'))->value('user_id');
                if ($principal) {
                    [$step, $onBehalf] = [$s, $principal];
                    break;
                }
            }
            if ($step === null) {
                throw ValidationException::withMessages(['workflow' => __('workflows.errors.not_approver')]);
            }
            WorkflowAction::create(['workflow_instance_id' => $locked->id, 'position' => $locked->current_position, 'workflow_step_id' => $step->id,
                'user_id' => $user->id, 'on_behalf_of_user_id' => $onBehalf, 'decision' => $approve ? 'approved' : 'rejected', 'comment' => $comment]);
            $this->audit->log('workflow.'.($approve ? 'approved' : 'rejected'), $locked, new: ['step' => $step->name, 'on_behalf_of' => $onBehalf]);
            if (! $approve) {
                $this->finish($locked, false, $comment);

                return;
            }
            if ($this->pendingSteps($locked)->isEmpty()) {
                $this->advance($locked, $locked->current_position + 1);
            }
        });
    }

    /** The requester withdraws a pending request. */
    public function cancel(WorkflowInstance $instance, User $user): void
    {
        if ($instance->status !== 'pending' || $instance->requester_user_id !== $user->id) {
            throw ValidationException::withMessages(['workflow' => __('workflows.errors.cannot_cancel')]);
        }
        $instance->forceFill(['status' => 'cancelled', 'completed_at' => now()])->save();
    }

    /** Close a pending instance because its subject was withdrawn elsewhere (no completion handler). */
    public function withdrawFor(Model $subject): void
    {
        WorkflowInstance::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->where('status', 'pending')
            ->update(['status' => 'cancelled', 'completed_at' => now()]);
    }

    /**
     * Pending instances the user can act on now.
     *
     * @return Collection<int, WorkflowInstance>
     */
    public function inbox(User $user): Collection
    {
        return WorkflowInstance::query()->with(['workflow:id,name', 'employee:id,public_id,display_name', 'requester:id,name'])
            ->where('status', 'pending')->where('requester_user_id', '!=', $user->id)->oldest()->limit(500)->get()
            ->filter(fn (WorkflowInstance $i) => $this->canAct($i, $user))->values();
    }

    public function url(WorkflowInstance $instance): string
    {
        $fn = self::$urls[$instance->subject_type] ?? null;

        return $fn ? $fn($instance) : route('tenant.workflows.inbox', ['tenant' => $this->context->get()->slug]);
    }

    /**
     * Escalate current groups that waited longer than their timer: escalation
     * approvers join and are notified (once per group). Returns count escalated.
     */
    public function escalateDue(): int
    {
        $n = 0;
        $due = WorkflowInstance::query()->where('status', 'pending')->whereNull('escalated_at')->whereNotNull('step_started_at')->limit(500)->get();
        foreach ($due as $instance) {
            $steps = $this->pendingSteps($instance)->filter(fn ($s) => $s->escalate_after_hours);
            $hours = $steps->min('escalate_after_hours');
            if (! $hours || $instance->step_started_at->copy()->addHours($hours)->isFuture()) {
                continue;
            }
            $instance->forceFill(['escalated_at' => now()])->save();
            WorkflowAction::create(['workflow_instance_id' => $instance->id, 'position' => $instance->current_position, 'decision' => 'escalated',
                'comment' => __('workflows.escalated_after', ['hours' => $hours])]);
            $this->audit->log('workflow.escalated', $instance, new: ['hours' => $hours]);
            $requesterName = $instance->employee?->display_name ?? $instance->requester?->name ?? '';
            foreach ($steps->flatMap(fn ($s) => $this->escalationUsers($s, $instance))->unique('id') as $u) {
                $u->notify(new RequestSubmittedNotification('workflow', $requesterName, __('workflows.escalated_prefix').' '.$instance->summary,
                    route('tenant.workflows.show', ['tenant' => $this->context->get()->slug, 'id' => $instance->id])));
            }
            $n++;
        }

        return $n;
    }

    /** Move to the first group at or after $position with an applicable step; finish when none remain. */
    private function advance(WorkflowInstance $instance, int $position): void
    {
        $steps = $this->steps($instance);
        foreach ($steps->pluck('position')->unique()->sort()->filter(fn ($p) => $p >= $position) as $p) {
            if ($steps->where('position', $p)->contains(fn ($s) => $this->applies($s, $instance))) {
                $instance->forceFill(['current_position' => $p, 'step_started_at' => now(), 'escalated_at' => null])->save();
                $requesterName = $instance->employee?->display_name ?? $instance->requester?->name ?? '';
                foreach ($this->approvers($instance) as $u) {
                    $u->notify(new RequestSubmittedNotification('workflow', $requesterName, $instance->summary, route('tenant.workflows.show', ['tenant' => $this->context->get()->slug, 'id' => $instance->id])));
                }

                return;
            }
        }
        $this->finish($instance, true, null);
    }

    private function finish(WorkflowInstance $instance, bool $approved, ?string $comment): void
    {
        $instance->forceFill(['status' => $approved ? 'approved' : 'rejected', 'completed_at' => now()])->save();
        if ($handler = self::$handlers[$instance->subject_type] ?? null) {
            $handler($instance, $approved);
        }
        $instance->loadMissing('requester');
        $instance->requester?->notify(new RequestDecidedNotification('workflow', $approved, $instance->summary, $comment, $this->url($instance)));
    }

    /** @return Collection<int, User> */
    private function resolve(WorkflowStep $step, WorkflowInstance $instance): Collection
    {
        $employee = $instance->employee_id ? Employee::query()->find($instance->employee_id) : null;

        return match ($step->approver_type) {
            'manager' => collect([$employee?->manager()->with('user')->first()?->user])->filter()->values(),
            'department_head' => collect([$employee?->department_id ? Employee::query()->with('user')->find(Department::query()->whereKey($employee->department_id)->value('head_employee_id'))?->user : null])->filter()->values(),
            'role' => $this->usersWithRole((string) $step->approver_role_key),
            'user' => collect([$step->approver_user_id ? User::query()->find($step->approver_user_id) : null])
                ->filter(fn ($u) => $u && $u->membershipFor($this->context->get())?->status === 'active')->values(),
            default => collect(),
        };
    }

    /** @return Collection<int, User> */
    private function escalationUsers(WorkflowStep $step, WorkflowInstance $instance): Collection
    {
        $users = $step->escalate_to_role_key ? $this->usersWithRole($step->escalate_to_role_key) : $this->fallbackApprovers($instance);

        return $users->reject(fn (User $u) => $u->id === $instance->requester_user_id)->values();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User> active delegates of these users
     */
    private function delegatesOf(Collection $users): Collection
    {
        if ($users->isEmpty()) {
            return collect();
        }
        $ids = ApprovalDelegation::query()->active()->whereIn('user_id', $users->pluck('id'))->pluck('delegate_user_id')->unique();
        if ($ids->isEmpty()) {
            return collect();
        }
        $active = TenantMembership::query()->where('status', 'active')->whereIn('user_id', $ids)->pluck('user_id');

        return User::query()->whereIn('id', $active)->get();
    }

    /** @return Collection<int, User> */
    private function usersWithRole(string $roleKey): Collection
    {
        $ids = TenantMembership::query()->where('status', 'active')->whereHas('roles', fn ($q) => $q->where('key', $roleKey))->pluck('user_id');

        return User::query()->whereIn('id', $ids)->get();
    }

    /** @return Collection<int, User> */
    private function fallbackApprovers(WorkflowInstance $instance): Collection
    {
        $ids = TenantMembership::query()->where('status', 'active')->pluck('user_id');

        return User::query()->whereIn('id', $ids)->where('id', '!=', $instance->requester_user_id)->get()
            ->filter(fn (User $u) => Gate::forUser($u)->allows('workflows.manage'))->values();
    }
}
