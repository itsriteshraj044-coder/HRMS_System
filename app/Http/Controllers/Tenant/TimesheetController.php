<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\Timesheet;
use App\Models\TimesheetEntry;
use App\Services\Access\RecordScope;
use App\Services\Hr\EmployeeImporter;
use App\Services\Work\TimesheetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimesheetController extends Controller
{
    public function __construct(
        private readonly TimesheetService $timesheets,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function my(Request $request): View
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $week = TimesheetService::weekStart($this->parseDate($request->query('week')));
        $sheet = $this->timesheets->sheet($me, $week);
        $sheet->loadMissing('entries');
        // Group entries into rows by project/task/description.
        $rows = $sheet->entries->groupBy(fn ($e) => ($e->project_id ?? 0).'|'.($e->task_id ?? 0).'|'.$e->description)->map(function ($group) use ($week) {
            $first = $group->first();
            $minutes = array_fill(0, 7, 0);
            foreach ($group as $e) {
                $minutes[(int) $week->diffInDays($e->work_date)] += $e->minutes;
            }

            return ['project_id' => $first->project_id, 'task_id' => $first->task_id, 'description' => $first->description,
                'hours' => array_map(fn ($m) => $m ? TimesheetService::formatMinutes($m) : '', $minutes)];
        })->values()->all();
        $projects = $this->timesheets->projectsFor($me);

        return view('tenant.timesheets.my', [
            'week' => $week, 'sheet' => $sheet, 'rows' => $rows,
            'projects' => $projects,
            'tasks' => Task::query()->whereIn('project_id', $projects->pluck('id'))->where('status', '!=', 'done')
                ->where(fn ($q) => $q->whereNull('assignee_employee_id')->orWhere('assignee_employee_id', $me->id))->orderBy('title')->get(['id', 'project_id', 'title']),
            'editable' => ! $sheet->exists || in_array($sheet->status, ['draft', 'rejected'], true),
            'recent' => Timesheet::query()->where('employee_id', $me->id)->latest('week_start')->limit(8)->get(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $me = $this->scope->employeeFor($request->user()) ?? abort(403);
        $request->validate([
            'week' => ['required', 'date'],
            'rows' => ['nullable', 'array', 'max:40'],
            'rows.*.project_id' => ['nullable', 'integer'], 'rows.*.task_id' => ['nullable', 'integer'],
            'rows.*.description' => ['nullable', 'string', 'max:500'],
            'rows.*.hours' => ['nullable', 'array', 'size:7'], 'rows.*.hours.*' => ['nullable', 'string', 'max:6'],
        ]);
        $week = TimesheetService::weekStart($request->input('week'));
        $rows = [];
        foreach ((array) $request->input('rows', []) as $row) {
            $minutes = [];
            foreach (array_values((array) ($row['hours'] ?? [])) as $d => $h) {
                $minutes[$d] = TimesheetService::parseMinutes($h);
            }
            if (array_filter($minutes) === []) {
                continue;
            }
            $rows[] = ['project_id' => $row['project_id'] ?? null, 'task_id' => $row['task_id'] ?? null, 'description' => $row['description'] ?? null, 'minutes' => $minutes];
        }
        $this->timesheets->save($me, $week, $rows, $request->boolean('submit'));

        return redirect()->route('tenant.timesheets.my', ['week' => $week->toDateString()])
            ->with('status', $request->boolean('submit') ? __('timesheets.submitted') : __('timesheets.saved'));
    }

    public function approvals(Request $request): View
    {
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'timesheets.approve');
        $me = $this->scope->employeeFor($request->user());

        return view('tenant.timesheets.approvals', [
            'sheets' => Timesheet::query()->with(['employee:id,public_id,first_name,last_name,display_name,photo_path', 'entries.project:id,name,code'])
                ->where('status', 'submitted')->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids ?: [0]))
                ->when($me, fn ($q) => $q->where('employee_id', '!=', $me->id))->orderBy('week_start')->paginate(20),
        ]);
    }

    public function decide(Request $request, int $id): RedirectResponse
    {
        $v = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'required_if:decision,reject', 'string', 'max:500']]);
        $this->timesheets->decide(Timesheet::query()->findOrFail($id), $request->user(), $v['decision'] === 'approve', $v['note'] ?? null);

        return back()->with('status', __('timesheets.decided'));
    }

    /** Hours by project and employee for a date range (submitted + approved), with CSV export. */
    public function report(Request $request): View|StreamedResponse
    {
        $from = $this->parseDate($request->query('from')) ?? today()->startOfMonth();
        $to = $this->parseDate($request->query('to')) ?? today()->endOfMonth();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $ids = $this->scope->visibleEmployeeIds($request->user(), 'timesheets.view');
        $projectId = (int) $request->query('project') ?: null;
        $includeDraft = false;
        $rows = TimesheetEntry::query()->join('timesheets', 'timesheets.id', '=', 'timesheet_entries.timesheet_id')
            ->whereBetween('timesheet_entries.work_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('timesheets.status', $includeDraft ? ['draft', 'submitted', 'approved'] : ['submitted', 'approved'])
            ->when($ids !== null, fn ($q) => $q->whereIn('timesheets.employee_id', $ids ?: [0]))
            ->when($projectId, fn ($q, $p) => $q->where('timesheet_entries.project_id', $p))
            ->groupBy('timesheets.employee_id', 'timesheet_entries.project_id')
            ->selectRaw('timesheets.employee_id, timesheet_entries.project_id, sum(timesheet_entries.minutes) as minutes, sum(case when timesheet_entries.is_billable then timesheet_entries.minutes else 0 end) as billable,
                sum(case when timesheets.status = ? then timesheet_entries.minutes else 0 end) as approved', ['approved'])
            ->get();
        $employees = Employee::query()->whereIn('id', $rows->pluck('employee_id')->unique())->pluck('display_name', 'id');
        $projects = Project::query()->whereIn('id', $rows->pluck('project_id')->filter()->unique())->get(['id', 'name', 'code'])->keyBy('id');

        if ($request->query('format') === 'csv') {
            $tenant = $this->context->get();

            return response()->streamDownload(function () use ($rows, $employees, $projects, $tenant) {
                $this->context->runAs($tenant, function () use ($rows, $employees, $projects) {
                    $out = fopen('php://output', 'w');
                    fputcsv($out, [__('timesheets.employee'), __('timesheets.project'), __('timesheets.hours'), __('timesheets.billable'), __('timesheets.approved_hours')]);
                    foreach ($rows as $r) {
                        fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], [
                            $employees[$r->employee_id] ?? '', $r->project_id ? ($projects[$r->project_id]->code ?? '').' '.($projects[$r->project_id]->name ?? '') : __('timesheets.no_project'),
                            round($r->minutes / 60, 2), round($r->billable / 60, 2), round($r->approved / 60, 2),
                        ]));
                    }
                    fclose($out);
                });
            }, 'timesheets-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('tenant.timesheets.report', [
            'rows' => $rows, 'employees' => $employees, 'projects' => $projects, 'from' => $from, 'to' => $to, 'projectId' => $projectId,
            'projectOptions' => Project::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
