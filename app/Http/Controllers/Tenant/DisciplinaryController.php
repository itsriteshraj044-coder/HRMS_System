<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\DisciplinaryCase;
use App\Models\Employee;
use App\Notifications\InfoNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Services\Support\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Disciplinary records. Managers see cases for people in their
 * disciplinary.view scope; the employee sees a case only once it is shared
 * with them, and can acknowledge it and add a written response.
 */
class DisciplinaryController extends Controller
{
    public function __construct(private readonly RecordScope $scope, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    private function canManage(Request $request, int $employeeId): bool
    {
        return Gate::allows('disciplinary.manage') && $this->scope->canSeeEmployee($request->user(), 'disciplinary.manage', $employeeId)
            && $this->scope->employeeFor($request->user())?->id !== $employeeId;
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $me = $this->scope->employeeFor($user);
        $ids = $this->scope->visibleEmployeeIds($user, 'disciplinary.view');
        $status = in_array($request->query('status'), DisciplinaryCase::STATUSES, true) ? $request->query('status') : null;

        return view('tenant.disciplinary.index', [
            'mine' => $me ? DisciplinaryCase::query()->where('employee_id', $me->id)->where('shared_with_employee', true)->latest()->get() : collect(),
            'cases' => DisciplinaryCase::query()->with('employee:id,public_id,display_name')
                ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', array_diff($ids ?: [0], array_filter([$me?->id])) ?: [0]))
                ->when($ids === null && $me, fn ($q) => $q->where('employee_id', '!=', $me->id))
                ->when($status, fn ($q, $s) => $q->where('status', $s))->latest()->paginate(25)->withQueryString(),
            'status' => $status,
            'employees' => Gate::allows('disciplinary.manage') ? $this->scope->applyToEmployees(Employee::query()->current(), $user, 'disciplinary.manage')
                ->when($me, fn ($q) => $q->whereKeyNot($me->id))->orderBy('display_name')->pluck('display_name', 'id')->all() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'employee_id' => ['required', Rule::exists('employees', 'id')->where('tenant_id', $this->context->id())],
            'type' => ['required', Rule::in(DisciplinaryCase::TYPES)], 'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'title' => ['required', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'],
        ]);
        abort_unless($this->canManage($request, (int) $v['employee_id']), 403);
        $case = DB::transaction(fn () => DisciplinaryCase::create($v + ['number' => app(NumberSequence::class)->formatted('DSC', 'disciplinary', $this->context->id()), 'created_by_user_id' => $request->user()->id]));
        $this->audit->log('disciplinary.opened', $case);

        return redirect()->route('tenant.disciplinary.show', $case)->with('status', __('disciplinary.saved'));
    }

    public function show(Request $request, DisciplinaryCase $case): View
    {
        $case->load(['employee', 'createdBy:id,name']);
        $isSubject = $case->employee->user_id === $request->user()->id;
        $canView = $isSubject ? $case->shared_with_employee : (Gate::allows('disciplinary.view') && $this->scope->canSeeEmployee($request->user(), 'disciplinary.view', $case->employee));
        abort_unless($canView, 404);

        return view('tenant.disciplinary.show', ['case' => $case, 'isSubject' => $isSubject, 'canManage' => ! $isSubject && $this->canManage($request, $case->employee_id),
            'tz' => $this->context->get()->timezone]);
    }

    public function update(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        abort_unless($this->canManage($request, $case->employee_id), 403);
        $v = $request->validate([
            'status' => ['required', Rule::in(DisciplinaryCase::STATUSES)], 'hearing_at' => ['nullable', 'date'], 'outcome' => ['nullable', 'string', 'max:5000'],
        ]);
        $share = $request->boolean('shared_with_employee');
        $wasShared = $case->shared_with_employee;
        $case->forceFill([
            'status' => $v['status'], 'outcome' => $v['outcome'] ?? null, 'shared_with_employee' => $share,
            'hearing_at' => isset($v['hearing_at']) ? Carbon::parse($v['hearing_at'], $this->context->get()->timezone)->setTimezone(config('app.timezone')) : null,
        ])->save();
        $this->audit->log('disciplinary.updated', $case, new: ['status' => $case->status, 'shared' => $share]);
        if ($share && ! $wasShared) {
            $case->employee->user?->notify(new InfoNotification('disciplinary_shared', ['number' => $case->number], route('tenant.disciplinary.show', $case)));
        }

        return back()->with('status', __('disciplinary.saved'));
    }

    public function acknowledge(Request $request, DisciplinaryCase $case): RedirectResponse
    {
        abort_unless($case->employee->user_id === $request->user()->id && $case->shared_with_employee, 404);
        $v = $request->validate(['employee_response' => ['nullable', 'string', 'max:5000']]);
        $case->forceFill(['employee_acknowledged_at' => $case->employee_acknowledged_at ?? now(), 'employee_response' => $v['employee_response'] ?? $case->employee_response])->save();
        $this->audit->log('disciplinary.acknowledged', $case);

        return back()->with('status', __('disciplinary.acknowledged'));
    }
}
