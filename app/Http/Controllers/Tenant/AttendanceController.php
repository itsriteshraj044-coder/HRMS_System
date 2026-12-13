<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRegularization;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Access\RecordScope;
use App\Services\Hr\EmployeeImporter;
use App\Services\Time\AttendanceService;
use App\Services\Time\WorkCalendar;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly WorkCalendar $calendar,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    /** My attendance: punch card, month calendar, regularisation requests. */
    public function my(Request $request): View
    {
        $me = $this->me($request);
        $month = $this->month($request);
        $records = AttendanceRecord::query()->where('employee_id', $me->id)
            ->whereBetween('work_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString().' 23:59:59'])
            ->get()->keyBy(fn ($r) => $r->work_date->toDateString());
        $today = $this->attendance->workDateFor($me, now());

        return view('tenant.attendance.my', [
            'employee' => $me,
            'month' => $month,
            'records' => $records,
            'holidays' => $this->calendar->holidays($me, $month->copy()->startOfMonth(), $month->copy()->endOfMonth()),
            'today' => $records->get($today->toDateString()) ?? AttendanceRecord::query()->where('employee_id', $me->id)->whereDate('work_date', $today)->first(),
            'todayDate' => $today,
            'shift' => $this->calendar->shiftFor($me, $today),
            'tz' => $this->calendar->timezone($me),
            'regularizations' => AttendanceRegularization::query()->where('employee_id', $me->id)->latest()->limit(10)->get(),
            'summary' => $records->groupBy('status')->map->count(),
        ]);
    }

    public function punch(Request $request): RedirectResponse
    {
        $loc = $request->validate(['lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'numeric', 'min:0']]);
        $record = $this->attendance->punch($this->me($request), $request->ip(), null, array_filter($loc, fn ($v) => $v !== null && $v !== ''));

        return back()->with('status', $record->check_out_at ? __('attendance.checked_out') : __('attendance.checked_in'));
    }

    public function regularize(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subDays(60)->toDateString()],
            'check_in' => ['required', 'date_format:H:i'],
            'check_out' => ['required', 'date_format:H:i', 'different:check_in'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $this->attendance->requestRegularization($this->me($request), $v);

        return back()->with('status', __('attendance.regularization_sent'));
    }

    public function cancelRegularization(Request $request, int $id): RedirectResponse
    {
        $reg = AttendanceRegularization::query()->where('employee_id', $this->me($request)->id)->where('status', 'pending')->findOrFail($id);
        $reg->forceFill(['status' => 'cancelled'])->save();

        return back()->with('status', __('attendance.regularization_cancelled'));
    }

    /** Daily team view (attendance.view scope). */
    public function team(Request $request): View
    {
        $f = $request->validate(['date' => ['nullable', 'date'], 'department' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(AttendanceRecord::STATUSES)]]);
        $date = isset($f['date']) ? Carbon::parse($f['date']) : now($this->context->get()->timezone)->startOfDay();
        $employees = $this->scope->applyToEmployees(Employee::query()->current(), $request->user(), 'attendance.view')
            ->with(['department:id,name', 'designation:id,name'])
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department_id', $d))
            ->whereDate('date_of_joining', '<=', $date->toDateString())
            ->orderBy('display_name')->paginate(50)->withQueryString();
        $records = AttendanceRecord::query()->whereIn('employee_id', $employees->pluck('id'))->whereDate('work_date', $date)->get()->keyBy('employee_id');

        $summary = AttendanceRecord::query()->whereDate('work_date', $date)
            ->when(($ids = $this->scope->visibleEmployeeIds($request->user(), 'attendance.view')) !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('tenant.attendance.team', [
            'date' => $date, 'employees' => $employees, 'records' => $records, 'filters' => $f, 'summary' => $summary,
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'canManage' => Gate::allows('attendance.manage'),
        ]);
    }

    public function manual(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($this->scope->canSeeEmployee($request->user(), 'attendance.manage', $employee), 403);
        $v = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'check_in' => ['nullable', 'date_format:H:i', 'required_with:check_out'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'status' => ['nullable', Rule::in(['present', 'half_day', 'absent', 'on_leave', 'holiday', 'weekly_off'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->attendance->manual($employee, $v['date'], $v['check_in'] ?? null, $v['check_out'] ?? null, $v['status'] ?? null, $v['notes'] ?? null);

        return back()->with('status', __('attendance.saved'));
    }

    public function approvals(Request $request): View
    {
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'attendance.approve');
        $pending = AttendanceRegularization::query()->with('employee:id,public_id,first_name,last_name,display_name,employee_code,photo_path,user_id')
            ->where('status', 'pending')
            ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
            ->whereHas('employee', fn ($q) => $q->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', $request->user()->id)))
            ->oldest()->paginate(25);

        return view('tenant.attendance.approvals', ['pending' => $pending]);
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:500']]);
        $reg = AttendanceRegularization::query()->with('employee')->findOrFail($id);
        $this->attendance->decideRegularization($reg, $request->user(), $v['decision'] === 'approve', $v['note'] ?? null);

        return back()->with('status', __('attendance.decided.'.$v['decision']));
    }

    /** Monthly register CSV (one row per employee-day) within the user's scope. */
    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'attendance.view');
        $tenant = $this->context->get();
        $query = AttendanceRecord::query()->with('employee:id,employee_code,display_name')
            ->whereBetween('work_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString().' 23:59:59'])
            ->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))->orderBy('work_date')->orderBy('employee_id');

        return response()->streamDownload(fn () => $this->context->runAs($tenant, function () use ($query, $tenant) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'employee_code', 'name', 'status', 'check_in', 'check_out', 'worked_minutes', 'late_minutes', 'early_exit_minutes', 'overtime_minutes', 'source']);
            $query->chunk(1000, function ($rows) use ($out, $tenant) {
                foreach ($rows as $r) {
                    fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], [
                        $r->work_date->toDateString(), $r->employee?->employee_code, $r->employee?->display_name, $r->status,
                        $r->check_in_at?->setTimezone($tenant->timezone)->format('H:i'), $r->check_out_at?->setTimezone($tenant->timezone)->format('H:i'),
                        $r->worked_minutes, $r->late_minutes, $r->early_exit_minutes, $r->overtime_minutes, $r->source,
                    ]));
                }
            });
            fclose($out);
        }), 'attendance-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function me(Request $request): Employee
    {
        return $this->scope->employeeFor($request->user()) ?? abort(404, __('attendance.errors.no_employee'));
    }

    private function month(Request $request): Carbon
    {
        $m = $request->query('month');

        return is_string($m) && preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', $m.'-01')->startOfDay() : now()->startOfMonth();
    }
}
