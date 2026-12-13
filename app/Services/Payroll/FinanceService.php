<?php

namespace App\Services\Payroll;

use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Reimbursement;
use App\Models\User;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Expense claims → reimbursements, employee loans/advances, benefit enrolment. */
class FinanceService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    // ---------------- Expenses ----------------

    /**
     * @param  list<array{expense_category_id:int,spent_on:string,description:string,amount:string,receipt?:?UploadedFile}>  $items
     */
    public function createClaim(Employee $employee, string $title, string $currency, array $items, bool $submit): ExpenseClaim
    {
        $currency = strtoupper($currency);
        $claim = DB::transaction(function () use ($employee, $title, $currency, $items) {
            $claim = ExpenseClaim::create(['employee_id' => $employee->id, 'title' => $title, 'currency' => $currency]);
            $total = 0;
            foreach ($items as $i => $row) {
                $category = ExpenseCategory::query()->where('is_active', true)->findOrFail($row['expense_category_id']);
                $amount = Money::toMinor($row['amount'], $currency);
                if ($amount <= 0) {
                    throw ValidationException::withMessages(["items.$i.amount" => __('expenses.errors.amount')]);
                }
                if ($category->max_amount_minor !== null && $amount > $category->max_amount_minor) {
                    throw ValidationException::withMessages(["items.$i.amount" => __('expenses.errors.over_limit', ['max' => Money::format($category->max_amount_minor, $currency)])]);
                }
                $receipt = isset($row['receipt']) && $row['receipt'] instanceof UploadedFile ? $this->storeReceipt($row['receipt']) : null;
                if ($category->requires_receipt && $receipt === null) {
                    throw ValidationException::withMessages(["items.$i.receipt" => __('expenses.errors.receipt_required', ['category' => $category->name])]);
                }
                ExpenseItem::create(['expense_claim_id' => $claim->id, 'expense_category_id' => $category->id, 'spent_on' => $row['spent_on'], 'description' => $row['description'], 'amount_minor' => $amount, 'receipt_path' => $receipt]);
                $total += $amount;
            }
            $claim->forceFill(['total_minor' => $total])->save();

            return $claim;
        });
        if ($submit) {
            $this->submitClaim($claim);
        }

        return $claim;
    }

    public function submitClaim(ExpenseClaim $claim): void
    {
        if ($claim->status !== 'draft') {
            throw ValidationException::withMessages(['action' => __('expenses.errors.not_draft')]);
        }
        $claim->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
        $this->audit->log('expense.submitted', $claim, new: ['total' => $claim->total_minor, 'currency' => $claim->currency]);
        $claim->employee->loadMissing('manager.user', 'user');
        $summary = $claim->title.' ('.Money::format($claim->total_minor, $claim->currency).')';
        $requester = $claim->employee->user ?? auth()->user();
        if ($requester && ($workflow = app(\App\Services\Workflow\WorkflowBindings::class)->workflowFor('expense'))) {
            app(\App\Services\Workflow\WorkflowService::class)->start($workflow, $claim, $requester, $claim->employee, $claim->employee->display_name.' — '.$summary,
                ['amount' => (float) Money::toDecimal($claim->total_minor, $claim->currency), 'currency' => $claim->currency]);
        } else {
            $claim->employee->manager?->user?->notify(new RequestSubmittedNotification('expense', $claim->employee->display_name, $summary, route('tenant.expenses.approvals', ['tenant' => $this->context->get()->slug])));
        }
    }

    public function decideClaim(ExpenseClaim $claim, User $user, bool $approve, ?string $note): void
    {
        if ($claim->employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('expenses.errors.own')]);
        }
        abort_unless($this->scope->canSeeEmployee($user, 'expenses.approve', $claim->employee), 403);
        if (app(\App\Services\Workflow\WorkflowService::class)->pendingFor($claim)) {
            throw ValidationException::withMessages(['action' => __('workflows.errors.follows_workflow')]);
        }
        $this->applyClaimDecision($claim, $user, $approve, $note);
    }

    /** Called by the workflow engine once the bound approval workflow finishes. */
    public function decideClaimFromWorkflow(ExpenseClaim $claim, ?User $by, bool $approve, ?string $note): void
    {
        if ($claim->status === 'submitted') {
            $this->applyClaimDecision($claim, $by, $approve, $note);
        }
    }

    private function applyClaimDecision(ExpenseClaim $claim, ?User $user, bool $approve, ?string $note): void
    {
        DB::transaction(function () use ($claim, $user, $approve, $note) {
            $claim = ExpenseClaim::query()->lockForUpdate()->findOrFail($claim->id);
            if ($claim->status !== 'submitted') {
                throw ValidationException::withMessages(['action' => __('expenses.errors.already_decided')]);
            }
            $claim->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by_user_id' => $user?->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            if ($approve) {
                Reimbursement::create(['employee_id' => $claim->employee_id, 'expense_claim_id' => $claim->id, 'currency' => $claim->currency, 'amount_minor' => $claim->total_minor]);
            }
        });
        $this->audit->log($approve ? 'expense.approved' : 'expense.rejected', $claim, new: ['note' => $note]);
        $claim->employee->user?->notify(new RequestDecidedNotification('expense', $approve, $claim->title, $note, route('tenant.expenses.my', ['tenant' => $this->context->get()->slug])));
    }

    public function cancelClaim(ExpenseClaim $claim): void
    {
        if (! in_array($claim->status, ['draft', 'submitted'], true)) {
            throw ValidationException::withMessages(['action' => __('expenses.errors.cannot_cancel')]);
        }
        $claim->forceFill(['status' => 'cancelled'])->save();
        app(\App\Services\Workflow\WorkflowService::class)->withdrawFor($claim);
    }

    public function payReimbursement(Reimbursement $r, string $method, ?string $reference): void
    {
        if ($r->status !== 'pending') {
            throw ValidationException::withMessages(['action' => __('expenses.errors.not_pending')]);
        }
        DB::transaction(function () use ($r, $method, $reference) {
            $r->forceFill(['status' => 'paid', 'method' => $method, 'reference' => $reference, 'paid_at' => now()])->save();
            if ($r->expense_claim_id) {
                ExpenseClaim::query()->whereKey($r->expense_claim_id)->update(['status' => 'reimbursed']);
            }
        });
        $this->audit->log('reimbursement.paid', $r, new: ['method' => $method]);
    }

    private function storeReceipt(UploadedFile $file): string
    {
        $tenant = $this->context->get();
        app(Entitlements::class)->assertStorageFor($tenant, (int) $file->getSize());
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime] ?? null;
        if ($ext === null) {
            throw ValidationException::withMessages(['receipt' => __('expenses.errors.receipt_type')]);
        }
        $path = TenantStorage::directory($tenant, 'expenses').'/'.Str::random(40).'.'.$ext;
        TenantStorage::disk()->put($path, file_get_contents($file->getRealPath()));

        return $path;
    }

    // ---------------- Loans ----------------

    public function requestLoan(Employee $employee, string $kind, string $currency, string $principal, int $installments, ?string $reason): Loan
    {
        $currency = strtoupper($currency);
        $loan = Loan::create([
            'employee_id' => $employee->id, 'kind' => $kind, 'currency' => $currency,
            'principal_minor' => Money::toMinor($principal, $currency), 'installments' => $installments, 'reason' => $reason,
        ]);
        $this->audit->log('loan.requested', $loan, new: ['kind' => $kind]);
        $employee->loadMissing('manager.user');

        return $loan;
    }

    /** Flat interest: total = principal × (1 + rate × months / 12); EMI rounded up. */
    public function approveLoan(Loan $loan, User $user, int $interestBp, string $startPeriod, ?string $note): void
    {
        if ($loan->status !== 'requested') {
            throw ValidationException::withMessages(['action' => __('loans.errors.not_requested')]);
        }
        if ($loan->employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('loans.errors.own')]);
        }
        $interest = Money::ratio($loan->principal_minor, $interestBp * $loan->installments, 10000 * 12);
        $total = $loan->principal_minor + $interest;
        $emi = intdiv($total + $loan->installments - 1, $loan->installments);
        $loan->forceFill([
            'status' => 'approved', 'interest_bp' => $interestBp, 'total_payable_minor' => $total, 'emi_minor' => $emi,
            'outstanding_minor' => $total, 'start_period' => $startPeriod, 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note,
        ])->save();
        $this->audit->log('loan.approved', $loan, new: ['emi' => $emi, 'start' => $startPeriod]);
        $loan->employee->user?->notify(new RequestDecidedNotification('loan', true, Money::format($loan->principal_minor, $loan->currency), $note, route('tenant.loans.my', ['tenant' => $this->context->get()->slug])));
    }

    public function rejectLoan(Loan $loan, User $user, ?string $note): void
    {
        if ($loan->status !== 'requested') {
            throw ValidationException::withMessages(['action' => __('loans.errors.not_requested')]);
        }
        $loan->forceFill(['status' => 'rejected', 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->audit->log('loan.rejected', $loan);
        $loan->employee->user?->notify(new RequestDecidedNotification('loan', false, Money::format($loan->principal_minor, $loan->currency), $note, route('tenant.loans.my', ['tenant' => $this->context->get()->slug])));
    }

    public function manualRepayment(Loan $loan, int $amount): void
    {
        if ($loan->status !== 'approved' || $amount <= 0 || $amount > $loan->outstanding_minor) {
            throw ValidationException::withMessages(['amount' => __('loans.errors.repayment')]);
        }
        DB::transaction(function () use ($loan, $amount) {
            LoanRepayment::create(['loan_id' => $loan->id, 'amount_minor' => $amount, 'method' => 'manual', 'paid_at' => now()]);
            $out = $loan->outstanding_minor - $amount;
            $loan->forceFill(['outstanding_minor' => $out, 'status' => $out === 0 ? 'closed' : 'approved'])->save();
        });
        $this->audit->log('loan.repayment', $loan, new: ['amount' => $amount]);
    }

    // ---------------- Benefits ----------------

    public function enroll(BenefitPlan $plan, Employee $employee, string $startDate, ?string $notes = null): BenefitEnrollment
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['action' => __('benefits.errors.inactive')]);
        }
        if (BenefitEnrollment::query()->where('benefit_plan_id', $plan->id)->where('employee_id', $employee->id)->where('status', 'enrolled')->exists()) {
            throw ValidationException::withMessages(['action' => __('benefits.errors.already')]);
        }
        $en = BenefitEnrollment::create(['benefit_plan_id' => $plan->id, 'employee_id' => $employee->id, 'start_date' => $startDate, 'notes' => $notes]);
        $this->audit->log('benefit.enrolled', $en, new: ['plan' => $plan->name, 'employee' => $employee->employee_code]);

        return $en;
    }

    public function endEnrollment(BenefitEnrollment $en, string $endDate): void
    {
        $en->forceFill(['status' => 'ended', 'end_date' => $endDate])->save();
        $this->audit->log('benefit.ended', $en);
    }
}
