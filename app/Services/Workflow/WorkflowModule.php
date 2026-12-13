<?php

namespace App\Services\Workflow;

use App\Models\FormSubmission;
use App\Models\HrLetter;
use App\Models\WorkflowInstance;

/** Registers what happens when a workflow finishes, per subject type. */
class WorkflowModule
{
    public static function register(): void
    {
        WorkflowService::onComplete('form_submission', function (WorkflowInstance $i, bool $approved) {
            FormSubmission::query()->whereKey($i->subject_id)->where('status', 'submitted')->update(['status' => $approved ? 'approved' : 'rejected']);
        }, function (WorkflowInstance $i) {
            $s = FormSubmission::query()->find($i->subject_id);

            return $s ? route('tenant.forms.submission', ['tenant' => app(\App\Support\Tenancy\TenantContext::class)->get()->slug, 'submission' => $s->public_id]) : route('tenant.forms.index');
        });

        // Leave and expense claims bound to a workflow: apply the final decision.
        $lastActor = fn (WorkflowInstance $i) => \App\Models\WorkflowAction::query()->with('user')->where('workflow_instance_id', $i->id)
            ->whereIn('decision', ['approved', 'rejected'])->latest('id')->first();
        WorkflowService::onComplete('leave_request', function (WorkflowInstance $i, bool $approved) use ($lastActor) {
            if ($req = \App\Models\LeaveRequest::query()->with('employee.user', 'leaveType')->find($i->subject_id)) {
                $a = $lastActor($i);
                app(\App\Services\Time\LeaveService::class)->decideFromWorkflow($req, $a?->user, $approved, $a?->comment);
            }
        }, fn () => route('tenant.leave.my', ['tenant' => app(\App\Support\Tenancy\TenantContext::class)->get()->slug]));
        WorkflowService::onComplete('expense_claim', function (WorkflowInstance $i, bool $approved) use ($lastActor) {
            if ($claim = \App\Models\ExpenseClaim::query()->with('employee.user')->find($i->subject_id)) {
                $a = $lastActor($i);
                app(\App\Services\Payroll\FinanceService::class)->decideClaimFromWorkflow($claim, $a?->user, $approved, $a?->comment);
            }
        }, fn () => route('tenant.expenses.my', ['tenant' => app(\App\Support\Tenancy\TenantContext::class)->get()->slug]));

        // An approved letter request moves to the HR queue; HR issues it.
        WorkflowService::onComplete('hr_letter', function (WorkflowInstance $i, bool $approved) {
            HrLetter::query()->whereKey($i->subject_id)->where('status', 'pending_approval')->update(['status' => $approved ? 'requested' : 'rejected']);
        }, function (WorkflowInstance $i) {
            $l = HrLetter::query()->find($i->subject_id);

            return $l ? route('tenant.letters.show', ['tenant' => app(\App\Support\Tenancy\TenantContext::class)->get()->slug, 'letter' => $l->public_id]) : route('tenant.letters.index');
        });
    }
}
