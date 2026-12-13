<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Time\LeaveService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeaveController extends Controller
{
    public function __construct(
        private readonly LeaveService $leave,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function my(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));
        $year = $this->leave->yearOf(now());
        $types = $this->typesFor($me);

        return view('tenant.leave.my', [
            'employee' => $me,
            'year' => $year,
            'range' => $this->leave->yearRange($year),
            'types' => $types,
            'balances' => $types->map(fn ($t) => [
                'type' => $t,
                'balance' => $t->isUnlimited() ? null : $this->leave->balance($me, $t, $year),
                'available' => $this->leave->available($me, $t, $year),
            ]),
            'requests' => LeaveRequest::query()->with('leaveType:id,name,color')->where('employee_id', $me->id)->latest('start_date')->paginate(15),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $v = $this->validateRequest($request);
        $onBehalf = false;
        if (! empty($v['employee_id']) && Gate::allows('leave.manage')) {
            $employee = Employee::query()->findOrFail($v['employee_id']);
            abort_unless($this->scope->canSeeEmployee($request->user(), 'leave.manage', $employee), 403);
            $onBehalf = true;
        } else {
            $employee = $this->scope->employeeFor($request->user()) ?? abort(404);
        }
        $this->leave->apply($employee, $v, $onBehalf);

        return back()->with('status', __('leave.applied'));
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $asManager = Gate::allows('leave.manage') && $this->scope->canSeeEmployee($request->user(), 'leave.manage', $leaveRequest->employee);
        abort_unless($asManager || $leaveRequest->employee->user_id === $request->user()->id, 403);
        $this->leave->cancel($leaveRequest, $request->user(), $asManager);

        return back()->with('status', __('leave.cancelled'));
    }

    public function approvals(Request $request): View
    {
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'leave.approve');
        $pending = LeaveRequest::query()->with(['employee', 'leaveType'])
            ->where('status', LeaveRequest::PENDING)
            ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
            ->whereHas('employee', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $request->user()->id)))
            ->oldest('start_date')->paginate(25);

        // Requests following a bound approval workflow are decided from the approvals inbox.
        $inWorkflow = \App\Models\WorkflowInstance::query()->where('subject_type', 'leave_request')->where('status', 'pending')
            ->whereIn('subject_id', $pending->pluck('id'))->pluck('id', 'subject_id')->all();

        return view('tenant.leave.approvals', ['pending' => $pending, 'leave' => $this->leave, 'inWorkflow' => $inWorkflow]);
    }

    public function decide(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:500']]);
        $v['decision'] === 'approve'
            ? $this->leave->approve($leaveRequest, $request->user(), $v['note'] ?? null)
            : $this->leave->reject($leaveRequest, $request->user(), $v['note'] ?? null);

        return back()->with('status', __('leave.decided.'.$v['decision']));
    }

    /** All requests visible to the user (leave.view scope), with filters and a team calendar strip. */
    public function index(Request $request): View
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
            'type' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'leave.view');
        $requests = LeaveRequest::query()->with(['employee:id,public_id,first_name,last_name,display_name,employee_code,photo_path', 'leaveType:id,name,color'])
            ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('leave_type_id', $t))
            ->when($f['from'] ?? null, fn ($q, $d) => $q->whereDate('end_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->whereDate('start_date', '<=', $d))
            ->when($f['q'] ?? null, fn ($q, $term) => $q->whereHas('employee', fn ($e) => $e->where('display_name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%')))
            ->latest('start_date')->paginate(25)->withQueryString();

        return view('tenant.leave.index', [
            'requests' => $requests, 'filters' => $f,
            'types' => LeaveType::query()->orderBy('name')->pluck('name', 'id'),
            'employees' => Gate::allows('leave.manage') ? $this->scope->applyToEmployees(Employee::query()->current(), $request->user(), 'leave.manage')->orderBy('display_name')->pluck('display_name', 'id') : collect(),
            'activeTypes' => LeaveType::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    // --- Leave types (leave.manage) ---

    public function types(): View
    {
        return view('tenant.leave.types', ['types' => LeaveType::query()->withCount('requests')->orderBy('name')->get()]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        $type = LeaveType::create($this->validatedType($request, null));
        app(AuditLogger::class)->log('leave_type.created', $type, new: ['key' => $type->key]);

        return back()->with('status', __('leave.types.saved'));
    }

    public function updateType(Request $request, int $id): RedirectResponse
    {
        $type = LeaveType::query()->findOrFail($id);
        $data = $this->validatedType($request, $type);
        unset($data['key']);
        $type->update($data);
        app(AuditLogger::class)->log('leave_type.updated', $type, new: $data);

        return back()->with('status', __('leave.types.saved'));
    }

    // --- Balances (leave.manage) ---

    public function balances(Request $request): View
    {
        $year = (int) ($request->query('year') ?: $this->leave->yearOf(now()));
        $employees = $this->scope->applyToEmployees(Employee::query()->current(), $request->user(), 'leave.manage')->orderBy('display_name')->paginate(20)->withQueryString();
        $types = LeaveType::query()->where('is_active', true)->whereNotNull('annual_quota')->orderBy('name')->get();
        $rows = $employees->getCollection()->map(fn ($e) => [
            'employee' => $e,
            'cells' => $types->filter(fn ($t) => ! $t->gender || $t->gender === $e->gender)->mapWithKeys(fn ($t) => [$t->id => [
                'balance' => $this->leave->balance($e, $t, $year), 'available' => $this->leave->available($e, $t, $year),
            ]]),
        ]);

        return view('tenant.leave.balances', ['year' => $year, 'employees' => $employees, 'rows' => $rows, 'types' => $types]);
    }

    public function adjust(Request $request): RedirectResponse
    {
        $tid = $this->context->id();
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('tenant_id', $tid)],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'delta' => ['required', 'regex:/^-?\d{1,3}(\.[05])?$/', 'not_in:0,0.0,-0,-0.0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $employee = Employee::query()->findOrFail($v['employee_id']);
        abort_unless($this->scope->canSeeEmployee($request->user(), 'leave.manage', $employee), 403);
        $this->leave->adjust($employee, LeaveType::query()->findOrFail($v['leave_type_id']), (int) $v['year'], bcadd($v['delta'], '0', 1), $v['reason']);

        return back()->with('status', __('leave.adjusted'));
    }

    private function typesFor(Employee $e)
    {
        return LeaveType::query()->where('is_active', true)->where(fn ($q) => $q->whereNull('gender')->orWhere('gender', $e->gender))->orderBy('name')->get();
    }

    private function validateRequest(Request $request): array
    {
        $tid = $this->context->id();

        return $request->validate([
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('tenant_id', $tid)->where('is_active', true)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'start_half' => ['nullable', 'boolean'],
            'end_half' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'employee_id' => ['nullable', Rule::exists('employees', 'id')->where('tenant_id', $tid)],
        ]);
    }

    private function validatedType(Request $request, ?LeaveType $type): array
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'key' => $type ? ['nullable'] : ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('leave_types', 'key')->where('tenant_id', $this->context->id())],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'annual_quota' => ['nullable', 'regex:/^\d{1,3}(\.[05])?$/'],
            'accrual' => ['required', Rule::in(['yearly', 'monthly'])],
            'max_carry_forward' => ['nullable', 'regex:/^\d{1,3}(\.[05])?$/'],
            'min_notice_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'max_consecutive_days' => ['nullable', 'integer', 'min:1', 'max:366'],
            'gender' => ['nullable', Rule::in(['female', 'male'])],
        ]);

        return [
            'name' => $v['name'],
            'key' => $type?->key ?? ($v['key'] ?? Str::limit(Str::snake(Str::ascii($v['name'])), 40, '')),
            'color' => strtoupper($v['color'] ?? '#4F46E5'),
            'annual_quota' => ($v['annual_quota'] ?? '') === '' ? null : $v['annual_quota'],
            'accrual' => $v['accrual'],
            'is_paid' => $request->boolean('is_paid'),
            'prorate_joiners' => $request->boolean('prorate_joiners'),
            'carry_forward' => $request->boolean('carry_forward'),
            'max_carry_forward' => ($v['max_carry_forward'] ?? '') === '' ? null : $v['max_carry_forward'],
            'allow_half_day' => $request->boolean('allow_half_day'),
            'allow_negative' => $request->boolean('allow_negative'),
            'min_notice_days' => (int) ($v['min_notice_days'] ?? 0),
            'max_consecutive_days' => $v['max_consecutive_days'] ?? null,
            'gender' => $v['gender'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
