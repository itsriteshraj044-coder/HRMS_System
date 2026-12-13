<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Services\Access\RecordScope;
use App\Services\Modules\ModuleManager;
use App\Services\Operations\AnnouncementService;
use App\Services\Time\AttendanceService;
use App\Services\Time\LeaveService;
use App\Services\Workflow\WorkflowService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * REST API v1 (JSON, Bearer token). Every endpoint applies the same
 * module, permission and record-scope rules as the web app and returns an
 * explicit field list (no encrypted identity/bank fields, ever).
 */
class ApiController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly ModuleManager $modules) {}

    private function module(string $key): void
    {
        abort_unless($this->modules->isUsable($key), 404, __('api.errors.module'));
    }

    private function me(Request $request): Employee
    {
        return $this->scope->employeeFor($request->user()) ?? abort(404, __('api.errors.no_employee'));
    }

    private function employeeData(Employee $e): array
    {
        return [
            'id' => $e->public_id, 'code' => $e->employee_code, 'name' => $e->display_name, 'first_name' => $e->first_name, 'last_name' => $e->last_name,
            'work_email' => $e->work_email, 'phone' => $e->phone, 'status' => $e->status, 'employment_type' => $e->employment_type,
            'department' => $e->department?->name, 'designation' => $e->designation?->name, 'branch' => $e->branch?->name,
            'manager' => $e->manager ? ['id' => $e->manager->public_id, 'name' => $e->manager->display_name] : null,
            'date_of_joining' => $e->date_of_joining?->toDateString(),
        ];
    }

    public function me_(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $this->scope->employeeFor($user)?->load('department', 'designation', 'branch', 'manager');

        return response()->json(['data' => [
            'user' => ['id' => $user->public_id ?? $user->id, 'name' => $user->name, 'email' => $user->email],
            'workspace' => ['slug' => $this->context->get()->slug, 'name' => $this->context->get()->name, 'timezone' => $this->context->get()->timezone],
            'employee' => $employee ? $this->employeeData($employee) : null,
            'token_abilities' => $user->currentAccessToken()->abilities,
        ]]);
    }

    public function employees(Request $request): JsonResponse
    {
        abort_unless(Gate::allows('employees.view'), 403);
        $q = trim((string) $request->query('q'));
        $page = $this->scope->applyToEmployees(Employee::query(), $request->user(), 'employees.view')
            ->with('department:id,name', 'designation:id,name', 'branch:id,name', 'manager:id,public_id,display_name')
            ->when($request->query('status') !== 'all', fn ($w) => $w->current())
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('display_name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('employee_code', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderBy('display_name')->paginate(min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json(['data' => $page->getCollection()->map(fn ($e) => $this->employeeData($e))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function employee(Request $request, Employee $employee): JsonResponse
    {
        abort_unless(Gate::allows('employees.view') && $this->scope->canSeeEmployee($request->user(), 'employees.view', $employee), 404);

        return response()->json(['data' => $this->employeeData($employee->load('department', 'designation', 'branch', 'manager'))]);
    }

    public function leaveBalances(Request $request, LeaveService $leave): JsonResponse
    {
        $this->module('leave');
        $me = $this->me($request);
        $year = $leave->yearOf(today());
        $data = LeaveType::query()->where('is_active', true)->orderBy('name')->get()->filter(fn ($t) => ! $t->gender || $t->gender === $me->gender)
            ->map(fn ($t) => ['type_id' => $t->id, 'type' => $t->name, 'available' => $leave->available($me, $t, $year), 'unlimited' => $t->isUnlimited()])->values();

        return response()->json(['data' => $data, 'meta' => ['year' => $year]]);
    }

    public function leaveRequests(Request $request): JsonResponse
    {
        $this->module('leave');
        $me = $this->me($request);

        return response()->json(['data' => LeaveRequest::query()->with('leaveType:id,name')->where('employee_id', $me->id)->latest('start_date')->limit(100)->get()
            ->map(fn ($r) => ['id' => $r->public_id, 'type' => $r->leaveType?->name, 'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(),
                'days' => (float) $r->days, 'status' => $r->status, 'reason' => $r->reason])]);
    }

    public function applyLeave(Request $request, LeaveService $leave): JsonResponse
    {
        $this->module('leave');
        abort_unless(Gate::allows('leave.apply'), 403);
        $v = $request->validate([
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('tenant_id', $this->context->id())],
            'start_date' => ['required', 'date'], 'end_date' => ['required', 'date'],
            'start_half' => ['nullable', 'boolean'], 'end_half' => ['nullable', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $r = $leave->apply($this->me($request), $v);

        return response()->json(['data' => ['id' => $r->public_id, 'status' => $r->status, 'days' => (float) $r->days]], 201);
    }

    public function attendanceToday(Request $request, AttendanceService $attendance): JsonResponse
    {
        $this->module('attendance');
        $me = $this->me($request);
        $date = $attendance->workDateFor($me, now());
        $r = AttendanceRecord::query()->where('employee_id', $me->id)->whereDate('work_date', $date->toDateString())->first();

        return response()->json(['data' => ['work_date' => $date->toDateString(), 'check_in_at' => $r?->check_in_at?->toIso8601String(),
            'check_out_at' => $r?->check_out_at?->toIso8601String(), 'status' => $r?->status, 'worked_minutes' => $r?->worked_minutes]]);
    }

    public function punch(Request $request, AttendanceService $attendance): JsonResponse
    {
        $this->module('attendance');
        abort_unless(Gate::allows('attendance.punch'), 403);
        $ctx = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'numeric', 'min:0'],
            'qr_site' => ['nullable', 'integer'], 'qr_code' => ['nullable', 'string', 'max:64']]);
        $r = $attendance->punch($this->me($request), $request->ip(), null, array_filter($ctx, fn ($v) => $v !== null && $v !== ''));

        return response()->json(['data' => ['work_date' => $r->work_date->toDateString(), 'check_in_at' => $r->check_in_at?->toIso8601String(), 'check_out_at' => $r->check_out_at?->toIso8601String()]]);
    }

    public function payslips(Request $request): JsonResponse
    {
        $this->module('payroll');
        abort_unless(Gate::allows('payroll.payslips'), 403);
        $me = $this->me($request);

        return response()->json(['data' => Payslip::query()->with('run:id,period,status')->where('employee_id', $me->id)->whereHas('run', fn ($q) => $q->where('status', 'paid'))->latest('id')->limit(36)->get()
            ->map(fn ($p) => ['id' => $p->public_id, 'period' => $p->run->period, 'currency' => $p->currency, 'gross_minor' => $p->gross_minor, 'deductions_minor' => $p->deductions_minor,
                'net_minor' => $p->net_minor, 'payable_days' => (float) $p->payable_days])]);
    }

    public function announcements(Request $request, AnnouncementService $announcements): JsonResponse
    {
        $this->module('announcements');
        abort_unless(Gate::allows('announcements.view'), 403);

        return response()->json(['data' => $announcements->visibleTo($request->user())->orderByDesc('is_pinned')->orderByDesc('publish_at')->limit(50)->get()
            ->map(fn (Announcement $a) => ['id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'pinned' => $a->is_pinned, 'published_at' => $a->publish_at->toIso8601String(),
                'requires_acknowledgement' => $a->requires_acknowledgement])]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->where('tenant_id', $this->context->id())->latest()->limit(50)->get();

        return response()->json(['data' => $items->map(fn ($n) => ['id' => $n->id, 'title' => $n->data['title'] ?? '', 'url' => $n->data['url'] ?? null,
            'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String()])->values(),
            'meta' => ['unread' => $request->user()->unreadNotifications()->where('tenant_id', $this->context->id())->count()]]);
    }

    public function readNotifications(Request $request): JsonResponse
    {
        $v = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['string']]);
        $q = $request->user()->unreadNotifications()->where('tenant_id', $this->context->id());
        if (! empty($v['ids'])) {
            $q->whereIn('id', $v['ids']);
        }

        return response()->json(['data' => ['marked' => $q->update(['read_at' => now()])]]);
    }

    public function approvals(Request $request, WorkflowService $workflows): JsonResponse
    {
        $this->module('workflows');

        return response()->json(['data' => $workflows->inbox($request->user())->map(fn ($i) => ['id' => $i->id, 'summary' => $i->summary, 'workflow' => $i->workflow->name,
            'requested_by' => $i->employee?->display_name ?? $i->requester?->name, 'created_at' => $i->created_at->toIso8601String()])]);
    }

    public function decide(Request $request, int $id, WorkflowService $workflows): JsonResponse
    {
        $this->module('workflows');
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'comment' => ['nullable', 'required_if:decision,reject', 'string', 'max:1000']]);
        $instance = \App\Models\WorkflowInstance::query()->findOrFail($id);
        $workflows->act($instance, $request->user(), $v['decision'] === 'approve', $v['comment'] ?? null);

        return response()->json(['data' => ['id' => $instance->id, 'status' => $instance->fresh()->status]]);
    }
}
