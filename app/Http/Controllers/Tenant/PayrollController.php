<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryComponent;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Hr\EmployeeImporter;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\SalaryService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(
        private readonly PayrollService $payroll,
        private readonly SalaryService $salaries,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Components ----

    public function components(): View
    {
        return view('tenant.payroll.components', ['components' => SalaryComponent::query()->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        $c = SalaryComponent::create($this->validatedComponent($request, null));
        $this->ensureSingleBasic($c);
        $this->audit->log('salary_component.created', $c, new: ['code' => $c->code]);

        return back()->with('status', __('payroll.components.saved'));
    }

    public function updateComponent(Request $request, int $id): RedirectResponse
    {
        $c = SalaryComponent::query()->findOrFail($id);
        $c->update($this->validatedComponent($request, $c));
        $this->ensureSingleBasic($c);
        $this->audit->log('salary_component.updated', $c, new: ['code' => $c->code]);

        return back()->with('status', __('payroll.components.saved'));
    }

    // ---- Salaries ----

    public function salaries(Request $request): View
    {
        $employees = $this->scope->applyToEmployees(Employee::query()->current(), $request->user(), 'payroll.view')
            ->with('designation:id,name')->orderBy('display_name')->paginate(30)->withQueryString();
        $current = EmployeeSalary::query()->whereIn('employee_id', $employees->pluck('id'))->whereDate('effective_from', '<=', today())
            ->orderBy('effective_from')->orderBy('id')->get()->keyBy('employee_id');

        return view('tenant.payroll.salaries', ['employees' => $employees, 'current' => $current]);
    }

    public function salary(Request $request, Employee $employee): View
    {
        abort_unless($this->scope->canSeeEmployee($request->user(), 'payroll.view', $employee), 403);

        return view('tenant.payroll.salary', [
            'employee' => $employee,
            'history' => EmployeeSalary::query()->where('employee_id', $employee->id)->orderByDesc('effective_from')->orderByDesc('id')->get(),
            'components' => SalaryComponent::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
            'currency' => $this->context->get()->currency,
        ]);
    }

    public function reviseSalary(Request $request, Employee $employee): RedirectResponse
    {
        $v = $request->validate([
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'effective_from' => ['required', 'date'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);
        $currency = strtoupper($v['currency']);
        $fixed = [];
        foreach ($v['amounts'] as $id => $amount) {
            if ($amount !== null && $amount !== '') {
                $fixed[(int) $id] = Money::toMinor($amount, $currency);
            }
        }
        $this->salaries->revise($employee, $currency, $v['effective_from'], $fixed, $v['remarks'] ?? null);

        return back()->with('status', __('payroll.salary.saved'));
    }

    // ---- Runs ----

    public function runs(): View
    {
        return view('tenant.payroll.runs', ['runs' => PayrollRun::query()->orderByDesc('period')->paginate(24), 'currency' => $this->context->get()->currency]);
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $v = $request->validate(['period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'currency' => ['required', 'string', 'size:3', 'alpha']]);
        $run = $this->payroll->createRun($v['period'], $v['currency']);

        return redirect()->route('tenant.payroll.runs.show', $run)->with('status', __('payroll.runs.created'));
    }

    public function showRun(PayrollRun $run): View
    {
        return view('tenant.payroll.run', [
            'run' => $run,
            'payslips' => Payslip::query()->where('payroll_run_id', $run->id)->orderBy('id')->get(),
            'adjustments' => PayrollAdjustment::query()->with('employee:id,display_name,employee_code')->where('period', $run->period)->latest()->get(),
            'employees' => Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id'),
        ]);
    }

    public function runAction(Request $request, PayrollRun $run): RedirectResponse
    {
        $v = $request->validate(['action' => ['required', Rule::in(['process', 'approve', 'paid', 'cancel'])]]);
        if (in_array($v['action'], ['approve', 'paid'], true)) {
            abort_unless(Gate::allows('payroll.approve'), 403);
        }
        match ($v['action']) {
            'process' => $this->payroll->process($run),
            'approve' => $this->payroll->approve($run, $request->user()),
            'paid' => $this->payroll->markPaid($run),
            'cancel' => $this->payroll->cancel($run),
        };

        return back()->with('status', __('payroll.runs.done.'.$v['action']));
    }

    public function storeAdjustment(Request $request, PayrollRun $run): RedirectResponse
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['action' => __('payroll.errors.locked')]);
        }
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
            'type' => ['required', Rule::in(['earning', 'deduction'])],
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
        ]);
        $adj = PayrollAdjustment::create(['employee_id' => $v['employee_id'], 'period' => $run->period, 'type' => $v['type'], 'label' => $v['label'], 'amount_minor' => Money::toMinor($v['amount'], $run->currency)]);
        $this->audit->log('payroll.adjustment_added', $adj, new: ['period' => $run->period, 'type' => $v['type']]);

        return back()->with('status', __('payroll.adjustments.saved'));
    }

    public function destroyAdjustment(PayrollRun $run, int $id): RedirectResponse
    {
        if (! $run->isEditable()) {
            throw ValidationException::withMessages(['action' => __('payroll.errors.locked')]);
        }
        PayrollAdjustment::query()->where('period', $run->period)->findOrFail($id)->delete();

        return back()->with('status', __('payroll.adjustments.deleted'));
    }

    /** Bank transfer file (CSV) for an approved or paid run. */
    public function bankFile(PayrollRun $run): StreamedResponse
    {
        abort_unless(in_array($run->status, ['approved', 'paid'], true), 422);
        $tenant = $this->context->get();
        $this->audit->log('payroll.bank_file', $run);

        return response()->streamDownload(fn () => $this->context->runAs($tenant, function () use ($run) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['employee_code', 'name', 'bank_name', 'account_number', 'routing_code', 'amount', 'currency', 'reference']);
            foreach (Payslip::query()->with('employee')->where('payroll_run_id', $run->id)->where('net_minor', '>', 0)->get() as $slip) {
                $e = $slip->employee;
                fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], [
                    $e->employee_code, $e->display_name, $e->bank_name, $e->bank_account_number, $e->bank_routing_code,
                    Money::toDecimal($slip->net_minor, $slip->currency), $slip->currency, 'SALARY '.$run->period,
                ]));
            }
            fclose($out);
        }), 'payroll-'.$run->period.'-bank.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---- Payslips ----

    public function myPayslips(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));

        return view('tenant.payroll.my-payslips', [
            'payslips' => Payslip::query()->with('run')->where('employee_id', $me->id)
                ->whereHas('run', fn ($q) => $q->where('status', 'paid'))->latest('id')->paginate(24),
        ]);
    }

    public function showPayslip(Request $request, Payslip $payslip): View
    {
        $this->authorizePayslip($request, $payslip);

        return view('tenant.payroll.payslip', ['payslip' => $payslip->load('run', 'employee')]);
    }

    public function payslipPdf(Request $request, Payslip $payslip): Response
    {
        $this->authorizePayslip($request, $payslip);
        $payslip->load('run');
        $pdf = Pdf::loadView('tenant.payroll.payslip-pdf', ['payslip' => $payslip, 'tenant' => $this->context->get()])
            ->setPaper('a4')->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false])->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="payslip-'.$payslip->run->period.'-'.preg_replace('/[^A-Za-z0-9_-]/', '', $payslip->employee_snapshot['code'] ?? 'x').'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Own payslips only once paid; others need payroll.view within scope. */
    private function authorizePayslip(Request $request, Payslip $payslip): void
    {
        $own = $payslip->employee?->user_id === $request->user()->id;
        if ($own) {
            abort_unless(Gate::allows('payroll.payslips') && $payslip->run?->status === 'paid', 403);

            return;
        }
        abort_unless(Gate::allows('payroll.view') && $this->scope->canSeeEmployee($request->user(), 'payroll.view', $payslip->employee_id), 403);
    }

    private function ensureSingleBasic(SalaryComponent $c): void
    {
        if ($c->is_basic) {
            SalaryComponent::query()->whereKeyNot($c->id)->update(['is_basic' => false]);
        }
    }

    private function validatedComponent(Request $request, ?SalaryComponent $c): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_]+$/', Rule::unique('salary_components', 'code')->where('tenant_id', $this->context->id())->ignore($c?->id)],
            'type' => ['required', Rule::in(SalaryComponent::TYPES)],
            'calculation' => ['required', Rule::in(SalaryComponent::CALCULATIONS)],
            'percent' => ['nullable', 'required_unless:calculation,fixed', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'gl_account' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);
        $isBasic = $request->boolean('is_basic');
        if ($isBasic && ($v['type'] !== 'earning' || $v['calculation'] !== 'fixed')) {
            throw ValidationException::withMessages(['is_basic' => __('payroll.errors.basic_fixed')]);
        }
        if ($v['calculation'] === 'percent_of_basic' && $isBasic) {
            throw ValidationException::withMessages(['calculation' => __('payroll.errors.basic_fixed')]);
        }

        return [
            'name' => $v['name'], 'code' => strtoupper($v['code']), 'type' => $v['type'], 'calculation' => $v['calculation'],
            'percent_bp' => $v['calculation'] === 'fixed' ? 0 : (int) bcmul($v['percent'], '100', 0),
            'is_basic' => $isBasic, 'taxable' => $request->boolean('taxable'), 'prorate' => $request->boolean('prorate'),
            'is_active' => $request->boolean('is_active'), 'sort_order' => (int) ($v['sort_order'] ?? 0),
            'gl_account' => $v['gl_account'] ?? null,
        ];
    }
}
