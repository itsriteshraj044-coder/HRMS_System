<?php

namespace App\Services\Reporting;

use App\Models\AttendanceRecord;
use App\Models\CourseAssignment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Access\RecordScope;
use App\Services\Customisation\CustomFieldService;
use App\Services\Modules\ModuleManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Standard reports and the employee report builder. Every report is
 * limited to the employees the viewer can see with reports.view; each
 * report returns ['columns' => [...], 'rows' => [[...]], 'summary' => [...]].
 */
class ReportService
{
    public const DIMENSIONS = ['department', 'branch', 'designation', 'employment_type', 'gender', 'status'];

    /** Builder columns (core). Custom fields are added as custom:{key}. */
    public const BUILDER_COLUMNS = ['employee_code', 'display_name', 'work_email', 'phone', 'department', 'designation', 'branch', 'manager',
        'employment_type', 'status', 'date_of_joining', 'exit_date', 'gender', 'date_of_birth', 'work_location'];

    public function __construct(private readonly RecordScope $scope, private readonly ModuleManager $modules, private readonly CustomFieldService $customFields) {}

    /** @return array<string, array{module:?string, permission:?string}> */
    public function catalogue(User $user): array
    {
        $all = [
            'headcount' => ['module' => null, 'permission' => null],
            'movement' => ['module' => null, 'permission' => null],
            'leave' => ['module' => 'leave', 'permission' => null],
            'attendance' => ['module' => 'attendance', 'permission' => null],
            'payroll' => ['module' => 'payroll', 'permission' => 'payroll.view'],
            'learning' => ['module' => 'learning', 'permission' => null],
        ];

        return array_filter($all, fn ($r) => ($r['module'] === null || $this->modules->isUsable($r['module'])) && ($r['permission'] === null || Gate::forUser($user)->allows($r['permission'])));
    }

    public function employees(User $user): Builder
    {
        return $this->scope->applyToEmployees(Employee::query(), $user, 'reports.view');
    }

    public function run(string $key, User $user, array $f): array
    {
        abort_unless(array_key_exists($key, $this->catalogue($user)), 404);

        return match ($key) {
            'headcount' => $this->headcount($user, in_array($f['by'] ?? '', self::DIMENSIONS, true) ? $f['by'] : 'department'),
            'movement' => $this->movement($user, $f['from'], $f['to']),
            'leave' => $this->leave($user, $f['from'], $f['to']),
            'attendance' => $this->attendance($user, $f['from'], $f['to']),
            'payroll' => $this->payroll($f['from'], $f['to']),
            'learning' => $this->learning($user),
        };
    }

    private function headcount(User $user, string $by): array
    {
        $rows = $this->employees($user)->current()->with(['department:id,name', 'branch:id,name', 'designation:id,name'])->get()
            ->groupBy(fn ($e) => match ($by) {
                'department' => $e->department?->name ?? '—', 'branch' => $e->branch?->name ?? '—', 'designation' => $e->designation?->name ?? '—',
                'employment_type' => __('employees.types.'.$e->employment_type), 'gender' => $e->gender ? __('employees.genders.'.$e->gender) : '—',
                default => __('employees.statuses.'.$e->status),
            })->map->count()->sortDesc();
        $total = $rows->sum();

        return ['columns' => [__('reports.dimensions.'.$by), __('reports.count'), __('reports.share')],
            'rows' => $rows->map(fn ($c, $k) => [$k, $c, $total ? round($c * 100 / $total, 1).'%' : '0%'])->values()->all(),
            'summary' => [__('reports.total') => $total]];
    }

    private function movement(User $user, Carbon $from, Carbon $to): array
    {
        $base = fn () => $this->employees($user);
        $joiners = $base()->whereBetween('date_of_joining', [$from->toDateString(), $to->toDateString()])->with('department:id,name')->get();
        $leavers = $base()->whereIn('status', Employee::EXITED)->whereBetween('exit_date', [$from->toDateString(), $to->toDateString()])->with('department:id,name')->get();
        $atStart = $base()->whereDate('date_of_joining', '<', $from)->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>=', $from))->count();
        $atEnd = $base()->whereDate('date_of_joining', '<=', $to)->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>', $to))->count();
        $avg = ($atStart + $atEnd) / 2;
        $rows = [];
        foreach ($joiners as $e) {
            $rows[] = [__('reports.joiner'), $e->display_name, $e->department?->name ?? '—', $e->date_of_joining->toDateString(), ''];
        }
        foreach ($leavers as $e) {
            $rows[] = [__('reports.leaver'), $e->display_name, $e->department?->name ?? '—', $e->exit_date->toDateString(), __('employees.statuses.'.$e->status)];
        }

        return ['columns' => [__('reports.movement_type'), __('reports.employee'), __('reports.dimensions.department'), __('reports.date'), __('reports.dimensions.status')],
            'rows' => $rows,
            'summary' => [__('reports.headcount_start') => $atStart, __('reports.headcount_end') => $atEnd, __('reports.joiners') => $joiners->count(),
                __('reports.leavers') => $leavers->count(), __('reports.attrition') => $avg > 0 ? round($leavers->count() * 100 / $avg, 1).'%' : '—']];
    }

    private function leave(User $user, Carbon $from, Carbon $to): array
    {
        $ids = $this->employees($user)->pluck('id');
        $rows = LeaveRequest::query()->with('leaveType:id,name')->whereIn('employee_id', $ids)->where('status', 'approved')
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()
            ->groupBy(fn ($r) => $r->leaveType?->name ?? '—')
            ->map(fn ($g) => [$g->count(), (float) $g->sum('days'), $g->pluck('employee_id')->unique()->count()])->sortByDesc(fn ($r) => $r[1]);

        return ['columns' => [__('reports.leave_type'), __('reports.requests'), __('reports.days'), __('reports.employees')],
            'rows' => $rows->map(fn ($r, $k) => [$k, $r[0], $r[1], $r[2]])->values()->all(),
            'summary' => [__('reports.days') => $rows->sum(fn ($r) => $r[1])]];
    }

    private function attendance(User $user, Carbon $from, Carbon $to): array
    {
        $ids = $this->employees($user)->pluck('id');
        $rows = AttendanceRecord::query()->whereIn('employee_id', $ids)->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $total = $rows->sum();

        return ['columns' => [__('reports.dimensions.status'), __('reports.count'), __('reports.share')],
            'rows' => $rows->map(fn ($c, $s) => [__('attendance.statuses.'.$s), $c, $total ? round($c * 100 / $total, 1).'%' : '0%'])->values()->all(),
            'summary' => [__('reports.total') => $total]];
    }

    private function payroll(Carbon $from, Carbon $to): array
    {
        $runs = PayrollRun::query()->whereIn('status', ['approved', 'paid'])->whereBetween('period', [$from->format('Y-m'), $to->format('Y-m')])->orderBy('period')->get();

        return ['columns' => [__('reports.period'), __('reports.employees'), __('reports.gross'), __('reports.deductions'), __('reports.net'), __('reports.employer_cost')],
            'rows' => $runs->map(fn ($r) => [$r->period.' ('.$r->currency.')', $r->employee_count, money($r->gross_minor, $r->currency), money($r->deductions_minor, $r->currency), money($r->net_minor, $r->currency), money($r->employer_cost_minor, $r->currency)])->all(),
            'summary' => [__('reports.runs') => $runs->count()]];
    }

    private function learning(User $user): array
    {
        $ids = $this->employees($user)->pluck('id');
        $rows = CourseAssignment::query()->with('course:id,title')->whereIn('employee_id', $ids)->get()->groupBy(fn ($a) => $a->course?->title ?? '—')
            ->map(fn ($g) => [$g->count(), $g->where('status', 'completed')->count(), $g->filter(fn ($a) => $a->isOverdue())->count()]);

        return ['columns' => [__('reports.course'), __('reports.assigned'), __('reports.completed'), __('reports.overdue'), __('reports.completion')],
            'rows' => $rows->map(fn ($r, $k) => [$k, $r[0], $r[1], $r[2], $r[0] ? round($r[1] * 100 / $r[0]).'%' : '—'])->values()->all(),
            'summary' => []];
    }

    // ---- Builder ----

    /** @return array<string, string> column key => label */
    public function builderColumns(): array
    {
        $cols = [];
        foreach (self::BUILDER_COLUMNS as $c) {
            $cols[$c] = __('reports.columns.'.$c);
        }
        foreach ($this->customFields->fields() as $f) {
            $cols['custom:'.$f->key] = $f->label;
        }

        return $cols;
    }

    /** @param array{columns:list<string>, status?:string, department_id?:?int, branch_id?:?int} $config */
    public function builder(User $user, array $config): array
    {
        $allowed = $this->builderColumns();
        $columns = array_values(array_filter($config['columns'] ?? [], fn ($c) => isset($allowed[$c]))) ?: ['employee_code', 'display_name', 'department'];
        $q = $this->employees($user)->with(['department:id,name', 'designation:id,name', 'branch:id,name', 'manager:id,display_name']);
        match ($config['status'] ?? 'current') {
            'current' => $q->current(), 'exited' => $q->whereIn('status', Employee::EXITED), default => null,
        };
        $q->when($config['department_id'] ?? null, fn ($w, $d) => $w->where('department_id', $d))->when($config['branch_id'] ?? null, fn ($w, $b) => $w->where('branch_id', $b));
        $employees = $q->orderBy('display_name')->limit(5000)->get();
        $custom = [];
        if (collect($columns)->contains(fn ($c) => str_starts_with($c, 'custom:'))) {
            $fields = $this->customFields->fields()->keyBy('id');
            foreach (\App\Models\CustomFieldValue::query()->where('entity_type', 'employee')->whereIn('entity_id', $employees->pluck('id'))->get() as $v) {
                if ($f = $fields->get($v->custom_field_id)) {
                    $custom[$v->entity_id][$f->key] = CustomFieldService::display($f, $v->value);
                }
            }
        }
        $rows = $employees->map(fn ($e) => array_map(fn ($c) => match (true) {
            str_starts_with($c, 'custom:') => $custom[$e->id][substr($c, 7)] ?? '—',
            $c === 'department' => $e->department?->name ?? '',
            $c === 'designation' => $e->designation?->name ?? '',
            $c === 'branch' => $e->branch?->name ?? '',
            $c === 'manager' => $e->manager?->display_name ?? '',
            $c === 'employment_type' => __('employees.types.'.$e->employment_type),
            $c === 'status' => __('employees.statuses.'.$e->status),
            $c === 'gender' => $e->gender ? __('employees.genders.'.$e->gender) : '',
            in_array($c, ['date_of_joining', 'exit_date', 'date_of_birth'], true) => $e->{$c}?->toDateString() ?? '',
            default => (string) $e->{$c},
        }, $columns))->all();

        return ['columns' => array_map(fn ($c) => $allowed[$c], $columns), 'keys' => $columns, 'rows' => $rows, 'summary' => [__('reports.total') => count($rows)]];
    }

    /** Headline numbers and series for the analytics dashboard. */
    public function analytics(User $user, string $timezone): array
    {
        $emp = fn () => $this->employees($user);
        $current = $emp()->current()->get(['id', 'department_id', 'gender', 'date_of_joining', 'status']);
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $m = now($timezone)->startOfMonth()->subMonths($i);
            $end = $m->copy()->endOfMonth();
            $months[] = [
                'label' => $m->isoFormat('MMM YY'),
                'joiners' => $emp()->whereBetween('date_of_joining', [$m->toDateString(), $end->toDateString()])->count(),
                'leavers' => $emp()->whereIn('status', Employee::EXITED)->whereBetween('exit_date', [$m->toDateString(), $end->toDateString()])->count(),
                'headcount' => $emp()->whereDate('date_of_joining', '<=', $end)->where(fn ($q) => $q->whereNull('exit_date')->orWhereDate('exit_date', '>', $end))->count(),
            ];
        }
        $tenure = $current->avg(fn ($e) => $e->date_of_joining ? $e->date_of_joining->diffInDays(today()) / 365.25 : null);
        $leavers12 = array_sum(array_column($months, 'leavers'));
        $avgHead = max(1, array_sum(array_column($months, 'headcount')) / 12);
        $deptNames = \App\Models\Department::query()->pluck('name', 'id');

        return [
            'headcount' => $current->count(),
            'probation' => $current->where('status', 'probation')->count(),
            'notice' => $current->where('status', 'notice')->count(),
            'avg_tenure' => $tenure !== null ? round($tenure, 1) : null,
            'attrition' => round($leavers12 * 100 / $avgHead, 1),
            'months' => $months,
            'departments' => $current->groupBy(fn ($e) => $deptNames[$e->department_id] ?? '—')->map->count()->sortDesc()->take(10)->all(),
            'gender' => $current->groupBy(fn ($e) => $e->gender ? __('employees.genders.'.$e->gender) : __('reports.not_recorded'))->map->count()->sortDesc()->all(),
            'on_leave_today' => $this->modules->isUsable('leave') ? LeaveRequest::query()->whereIn('employee_id', $current->pluck('id'))->where('status', 'approved')
                ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count() : null,
            'present_today' => $this->modules->isUsable('attendance') ? AttendanceRecord::query()->whereIn('employee_id', $current->pluck('id'))->whereDate('work_date', now($timezone)->toDateString())
                ->whereNotNull('check_in_at')->count() : null,
        ];
    }
}
