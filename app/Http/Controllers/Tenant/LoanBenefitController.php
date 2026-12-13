<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\Loan;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Payroll\FinanceService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Employee loans / salary advances and benefit plans. */
class LoanBenefitController extends Controller
{
    public function __construct(
        private readonly FinanceService $finance,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    // ---- Loans ----

    public function myLoans(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));

        return view('tenant.loans.my', ['loans' => Loan::query()->with('repayments')->where('employee_id', $me->id)->latest()->get(), 'currency' => $this->context->get()->currency]);
    }

    public function requestLoan(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404);
        $v = $request->validate([
            'kind' => ['required', Rule::in(['loan', 'advance'])],
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/', 'not_in:0,0.0,0.00'],
            'installments' => ['required', 'integer', 'min:1', 'max:120'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->finance->requestLoan($me, $v['kind'], $this->context->get()->currency, $v['amount'], (int) $v['installments'], $v['reason']);

        return back()->with('status', __('loans.requested'));
    }

    public function loans(Request $request): View
    {
        $status = in_array($request->query('status'), ['requested', 'approved', 'closed', 'rejected'], true) ? $request->query('status') : 'requested';

        return view('tenant.loans.index', ['loans' => Loan::query()->with('employee')->where('status', $status)->latest()->paginate(25)->withQueryString(), 'status' => $status]);
    }

    public function decideLoan(Request $request, Loan $loan): RedirectResponse
    {
        $v = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'interest' => ['nullable', 'required_if:decision,approve', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'start_period' => ['nullable', 'required_if:decision,approve', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $v['decision'] === 'approve'
            ? $this->finance->approveLoan($loan, $request->user(), (int) bcmul($v['interest'], '100', 0), $v['start_period'], $v['note'] ?? null)
            : $this->finance->rejectLoan($loan, $request->user(), $v['note'] ?? null);

        return back()->with('status', __('loans.decided.'.$v['decision']));
    }

    public function repay(Request $request, Loan $loan): RedirectResponse
    {
        $v = $request->validate(['amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/']]);
        $this->finance->manualRepayment($loan, Money::toMinor($v['amount'], $loan->currency));

        return back()->with('status', __('loans.repaid'));
    }

    // ---- Benefits ----

    public function benefits(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user());

        return view('tenant.benefits.index', [
            'plans' => BenefitPlan::query()->withCount(['enrollments as enrolled_count' => fn ($q) => $q->where('status', 'enrolled')])->orderBy('name')->get(),
            'mine' => $me ? BenefitEnrollment::query()->with('plan')->where('employee_id', $me->id)->latest()->get() : collect(),
            'me' => $me,
            'employees' => Gate::allows('benefits.manage') ? Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id') : collect(),
            'enrollments' => Gate::allows('benefits.manage') ? BenefitEnrollment::query()->with(['plan:id,name', 'employee:id,display_name'])->where('status', 'enrolled')->latest()->limit(50)->get() : collect(),
            'currency' => $this->context->get()->currency,
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(BenefitPlan::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'employee_contribution' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'employer_contribution' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
        ]);
        $cur = strtoupper($v['currency']);
        $plan = BenefitPlan::create([
            'name' => $v['name'], 'category' => $v['category'], 'description' => $v['description'] ?? null, 'currency' => $cur,
            'employee_contribution_minor' => Money::toMinor($v['employee_contribution'] ?? '0', $cur),
            'employer_contribution_minor' => Money::toMinor($v['employer_contribution'] ?? '0', $cur),
            'self_enroll' => $request->boolean('self_enroll'),
        ]);
        app(AuditLogger::class)->log('benefit_plan.created', $plan, new: ['name' => $plan->name]);

        return back()->with('status', __('benefits.saved'));
    }

    public function togglePlan(int $id): RedirectResponse
    {
        $plan = BenefitPlan::query()->findOrFail($id);
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('status', __('benefits.saved'));
    }

    public function enroll(Request $request, int $planId): RedirectResponse
    {
        $plan = BenefitPlan::query()->findOrFail($planId);
        $v = $request->validate(['employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())], 'start_date' => ['required', 'date']]);
        if (! empty($v['employee_id'])) {
            abort_unless(Gate::allows('benefits.manage'), 403);
            $employee = Employee::query()->findOrFail($v['employee_id']);
        } else {
            abort_unless(Gate::allows('benefits.enroll') && $plan->self_enroll, 403);
            $employee = $this->scope->employeeFor($request->user()) ?? abort(404);
        }
        $this->finance->enroll($plan, $employee, $v['start_date']);

        return back()->with('status', __('benefits.enrolled'));
    }

    public function enrollEmployee(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'plan_id' => ['required', Rule::exists('benefit_plans', 'id')->where('tenant_id', $this->context->id())],
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
        ]);

        return $this->enroll($request, (int) $v['plan_id']);
    }

    public function endEnrollment(Request $request, int $id): RedirectResponse
    {
        $en = BenefitEnrollment::query()->with('employee')->findOrFail($id);
        abort_unless(Gate::allows('benefits.manage') || $en->employee->user_id === $request->user()->id, 403);
        $v = $request->validate(['end_date' => ['required', 'date', 'after_or_equal:'.$en->start_date->toDateString()]]);
        $this->finance->endEnrollment($en, $v['end_date']);

        return back()->with('status', __('benefits.ended'));
    }
}
