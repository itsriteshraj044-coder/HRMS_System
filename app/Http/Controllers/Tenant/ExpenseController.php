<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\Reimbursement;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Payroll\FinanceService;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ExpenseController extends Controller
{
    public function __construct(
        private readonly FinanceService $finance,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function my(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));

        return view('tenant.expenses.my', [
            'claims' => ExpenseClaim::query()->with('items.category:id,name')->where('employee_id', $me->id)->latest()->paginate(15),
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'currency' => $this->context->get()->currency,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404);
        $v = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('tenant_id', $this->context->id())->where('is_active', true)],
            'items.*.spent_on' => ['required', 'date', 'before_or_equal:today'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'items.*.receipt' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,pdf', 'max:5120'],
            'submit' => ['nullable', 'boolean'],
        ]);
        $items = [];
        foreach ($v['items'] as $i => $row) {
            $items[] = $row + ['receipt' => $request->file("items.$i.receipt")];
        }
        $this->finance->createClaim($me, $v['title'], $v['currency'], $items, $request->boolean('submit'));

        return back()->with('status', $request->boolean('submit') ? __('expenses.submitted') : __('expenses.saved'));
    }

    public function submit(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        abort_unless($claim->employee->user_id === $request->user()->id, 403);
        $this->finance->submitClaim($claim);

        return back()->with('status', __('expenses.submitted'));
    }

    public function cancel(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        abort_unless($claim->employee->user_id === $request->user()->id, 403);
        $this->finance->cancelClaim($claim);

        return back()->with('status', __('expenses.cancelled'));
    }

    public function approvals(Request $request): View
    {
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'expenses.approve');

        $claims = ExpenseClaim::query()->with(['employee', 'items.category:id,name'])->where('status', 'submitted')
            ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
            ->whereHas('employee', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $request->user()->id)))
            ->oldest('submitted_at')->paginate(20);

        return view('tenant.expenses.approvals', [
            'claims' => $claims,
            'inWorkflow' => \App\Models\WorkflowInstance::query()->where('subject_type', 'expense_claim')->where('status', 'pending')
                ->whereIn('subject_id', $claims->pluck('id'))->pluck('id', 'subject_id')->all(),
        ]);
    }

    public function decide(Request $request, ExpenseClaim $claim): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:500']]);
        $this->finance->decideClaim($claim, $request->user(), $v['decision'] === 'approve', $v['note'] ?? null);

        return back()->with('status', __('expenses.decided.'.$v['decision']));
    }

    public function index(Request $request): View
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['submitted', 'approved', 'rejected', 'reimbursed', 'cancelled', 'draft'])]]);
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'expenses.view');

        return view('tenant.expenses.index', [
            'claims' => ExpenseClaim::query()->with('employee')->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
                ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->latest()->paginate(25)->withQueryString(),
            'filters' => $f,
        ]);
    }

    public function receipt(Request $request, int $itemId): Response
    {
        $item = ExpenseItem::query()->with('claim.employee')->findOrFail($itemId);
        $employee = $item->claim->employee;
        $allowed = $employee->user_id === $request->user()->id
            || (Gate::allows('expenses.view') && $this->scope->canSeeEmployee($request->user(), 'expenses.view', $employee))
            || (Gate::allows('expenses.approve') && $this->scope->canSeeEmployee($request->user(), 'expenses.approve', $employee));
        abort_unless($allowed && $item->receipt_path && TenantStorage::owns($this->context->get(), $item->receipt_path), 404);

        return response(TenantStorage::disk()->get($item->receipt_path), 200, [
            'Content-Type' => TenantStorage::disk()->mimeType($item->receipt_path) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="receipt-'.$item->id.'.'.pathinfo($item->receipt_path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // ---- Categories (expenses.manage) ----

    public function categories(): View
    {
        return view('tenant.expenses.categories', ['categories' => ExpenseCategory::query()->orderBy('name')->get(), 'currency' => $this->context->get()->currency]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('expense_categories', 'code')->where('tenant_id', $this->context->id())],
            'max_amount' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
        ]);
        $cat = ExpenseCategory::create([
            'name' => $v['name'], 'code' => strtoupper($v['code']),
            'max_amount_minor' => ($v['max_amount'] ?? '') !== '' ? Money::toMinor($v['max_amount'], $this->context->get()->currency) : null,
            'requires_receipt' => $request->boolean('requires_receipt'),
        ]);
        app(AuditLogger::class)->log('expense_category.created', $cat, new: ['code' => $cat->code]);

        return back()->with('status', __('expenses.categories.saved'));
    }

    public function toggleCategory(int $id): RedirectResponse
    {
        $cat = ExpenseCategory::query()->findOrFail($id);
        $cat->update(['is_active' => ! $cat->is_active]);

        return back()->with('status', __('expenses.categories.saved'));
    }

    // ---- Reimbursements (reimbursements.manage) ----

    public function reimbursements(Request $request): View
    {
        $status = in_array($request->query('status'), ['pending', 'scheduled', 'paid'], true) ? $request->query('status') : 'pending';

        return view('tenant.expenses.reimbursements', [
            'items' => Reimbursement::query()->with(['employee', 'claim:id,public_id,title'])->where('status', $status)->latest()->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function payReimbursement(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['method' => ['required', Rule::in(['bank_transfer', 'cash'])], 'reference' => ['nullable', 'string', 'max:120']]);
        $this->finance->payReimbursement(Reimbursement::query()->findOrFail($id), $v['method'], $v['reference'] ?? null);

        return back()->with('status', __('expenses.reimbursement_paid'));
    }
}
