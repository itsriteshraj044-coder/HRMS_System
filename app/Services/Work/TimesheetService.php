<?php

namespace App\Services\Work;

use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\Timesheet;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Notifications\Hr\RequestDecidedNotification;
use App\Notifications\Hr\RequestSubmittedNotification;
use App\Services\Access\RecordScope;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Weekly timesheets (Monday–Sunday). Rows are project/task + minutes per
 * day; draft or rejected sheets can be edited, submitted sheets go to the
 * reporting manager (or anyone with timesheets.approve over the employee).
 */
class TimesheetService
{
    public const MAX_DAY_MINUTES = 1440;

    public function __construct(
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public static function weekStart(Carbon|string|null $date = null): Carbon
    {
        return Carbon::parse($date ?? today())->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /** Parse "7.5", "7,5", "7:30" or "45m" into minutes; null for blank. */
    public static function parseMinutes(?string $value): ?int
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $v, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^(\d{1,4})m$/i', $v, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^\d{1,2}([.,]\d{1,2})?$/', $v)) {
            return (int) round((float) str_replace(',', '.', $v) * 60);
        }
        throw ValidationException::withMessages(['entries' => __('timesheets.errors.format', ['value' => $v])]);
    }

    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** Projects an employee may log time against: active, and open to everyone or listing them. */
    public function projectsFor(Employee $employee)
    {
        return Project::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereDoesntHave('members')->orWhereHas('members', fn ($m) => $m->where('employees.id', $employee->id))->orWhere('manager_employee_id', $employee->id))
            ->orderBy('name')->get(['id', 'name', 'code', 'is_billable']);
    }

    public function sheet(Employee $employee, Carbon $weekStart): Timesheet
    {
        // whereDate: the stored value may carry a time part depending on the driver.
        return Timesheet::query()->where('employee_id', $employee->id)->whereDate('week_start', $weekStart->toDateString())->first()
            ?? new Timesheet(['employee_id' => $employee->id, 'week_start' => $weekStart->toDateString()]);
    }

    /**
     * @param  list<array{project_id:?int, task_id:?int, description:?string, minutes:array<int,int|null>}>  $rows  minutes keyed 0 (Mon) … 6 (Sun)
     */
    public function save(Employee $employee, Carbon $weekStart, array $rows, bool $submit): Timesheet
    {
        $sheet = $this->sheet($employee, $weekStart);
        if ($sheet->exists && ! in_array($sheet->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['entries' => __('timesheets.errors.locked')]);
        }
        $allowed = $this->projectsFor($employee)->keyBy('id');
        $perDay = array_fill(0, 7, 0);
        $entries = [];
        foreach ($rows as $i => $row) {
            $projectId = $row['project_id'] ? (int) $row['project_id'] : null;
            if ($projectId !== null && ! $allowed->has($projectId)) {
                throw ValidationException::withMessages(["rows.$i.project_id" => __('timesheets.errors.project')]);
            }
            $taskId = $row['task_id'] ? (int) $row['task_id'] : null;
            if ($taskId !== null && ! Task::query()->whereKey($taskId)->where('project_id', $projectId)->exists()) {
                throw ValidationException::withMessages(["rows.$i.task_id" => __('timesheets.errors.task')]);
            }
            foreach ($row['minutes'] as $d => $min) {
                if (! $min) {
                    continue;
                }
                $perDay[$d] += $min;
                $entries[] = ['project_id' => $projectId, 'task_id' => $taskId, 'work_date' => $weekStart->copy()->addDays($d)->toDateString(),
                    'minutes' => $min, 'is_billable' => $projectId ? (bool) $allowed[$projectId]->is_billable : false, 'description' => $row['description'] ?: null];
            }
        }
        foreach ($perDay as $d => $total) {
            if ($total > self::MAX_DAY_MINUTES) {
                throw ValidationException::withMessages(['entries' => __('timesheets.errors.day_limit', ['day' => $weekStart->copy()->addDays($d)->isoFormat('ddd D MMM')])]);
            }
        }
        if ($submit && $entries === []) {
            throw ValidationException::withMessages(['entries' => __('timesheets.errors.empty')]);
        }

        DB::transaction(function () use ($sheet, $entries, $submit) {
            $sheet->status = $submit ? 'submitted' : 'draft';
            $sheet->total_minutes = array_sum(array_column($entries, 'minutes'));
            $sheet->billable_minutes = array_sum(array_map(fn ($e) => $e['is_billable'] ? $e['minutes'] : 0, $entries));
            $sheet->submitted_at = $submit ? now() : null;
            $sheet->decided_by_user_id = null;
            $sheet->decided_at = null;
            $sheet->save();
            $sheet->entries()->delete();
            foreach ($entries as $e) {
                TimesheetEntry::create($e + ['timesheet_id' => $sheet->id]);
            }
        });

        if ($submit) {
            $employee->loadMissing('manager.user');
            $employee->manager?->user?->notify(new RequestSubmittedNotification('timesheet', $employee->display_name,
                __('timesheets.week_of', ['date' => $weekStart->toFormattedDateString()]).' · '.self::formatMinutes($sheet->total_minutes),
                route('tenant.timesheets.approvals', ['tenant' => $this->context->get()->slug])));
        }

        return $sheet;
    }

    public function decide(Timesheet $sheet, User $user, bool $approve, ?string $note): void
    {
        if ($sheet->status !== 'submitted') {
            throw ValidationException::withMessages(['action' => __('timesheets.errors.not_submitted')]);
        }
        $sheet->loadMissing('employee.user');
        if ($sheet->employee->user_id === $user->id) {
            throw ValidationException::withMessages(['action' => __('timesheets.errors.own')]);
        }
        abort_unless($this->scope->canSeeEmployee($user, 'timesheets.approve', $sheet->employee), 403);
        $sheet->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by_user_id' => $user->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->audit->log('timesheet.'.$sheet->status, $sheet);
        $sheet->employee->user?->notify(new RequestDecidedNotification('timesheet', $approve, __('timesheets.week_of', ['date' => $sheet->week_start->toFormattedDateString()]), $note,
            route('tenant.timesheets.my', ['tenant' => $this->context->get()->slug, 'week' => $sheet->week_start->toDateString()])));
    }
}
