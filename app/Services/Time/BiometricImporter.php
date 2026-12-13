<?php

namespace App\Services\Time;

use App\Models\AttendanceImport;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Hr\EmployeeImporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports punches exported from biometric / access-control devices (CSV or
 * XLSX): columns employee_code, punch_time (Y-m-d H:i[:s] in the
 * workspace time zone), optional direction (in/out). Punches are grouped
 * per employee and work date (night shifts respected); the earliest is the
 * check-in and the latest the check-out. HR corrections (manual /
 * regularised records) are never overwritten.
 */
class BiometricImporter
{
    public const MAX_ROWS = 20000;

    public function __construct(private readonly AttendanceService $attendance, private readonly WorkCalendar $calendar, private readonly AuditLogger $audit) {}

    /** @return AttendanceImport summary */
    public function import(string $path, string $format, string $fileName, User $user, string $timezone): AttendanceImport
    {
        $errors = [];
        $rows = EmployeeImporter::readRows($path, $format);
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), array_shift($rows) ?? []);
        $iCode = array_search('employee_code', $header, true);
        $iTime = array_search('punch_time', $header, true);
        $iDir = array_search('direction', $header, true);
        if ($iCode === false || $iTime === false) {
            return AttendanceImport::create(['user_id' => $user->id, 'file_name' => $fileName, 'errors' => [__('attendance.import.missing_columns')]]);
        }
        $rows = array_slice($rows, 0, self::MAX_ROWS);
        $employees = Employee::query()->with('branch')->get()->keyBy(fn ($e) => mb_strtolower($e->employee_code));

        /** @var array<string, array{employee:Employee, date:string, in:list<Carbon>, out:list<Carbon>, any:list<Carbon>}> $groups */
        $groups = [];
        foreach ($rows as $n => $row) {
            $line = $n + 2;
            $code = mb_strtolower(trim((string) ($row[$iCode] ?? '')));
            $raw = trim((string) ($row[$iTime] ?? ''));
            if ($code === '' && $raw === '') {
                continue;
            }
            $employee = $employees[$code] ?? null;
            if (! $employee) {
                $errors[] = __('attendance.import.unknown_employee', ['line' => $line, 'code' => $row[$iCode] ?? '']);

                continue;
            }
            try {
                $at = Carbon::parse($raw, $timezone)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                $errors[] = __('attendance.import.bad_time', ['line' => $line, 'value' => $raw]);

                continue;
            }
            if ($at->isFuture()) {
                $errors[] = __('attendance.import.future', ['line' => $line]);

                continue;
            }
            $date = $this->attendance->workDateFor($employee, $at)->toDateString();
            $key = $employee->id.'|'.$date;
            $groups[$key] ??= ['employee' => $employee, 'date' => $date, 'in' => [], 'out' => [], 'any' => []];
            $dir = $iDir !== false ? strtolower(trim((string) ($row[$iDir] ?? ''))) : '';
            $bucket = in_array($dir, ['in', 'i', 'check-in', 'checkin'], true) ? 'in' : (in_array($dir, ['out', 'o', 'check-out', 'checkout'], true) ? 'out' : 'any');
            $groups[$key][$bucket][] = $at;
        }

        $records = 0;
        $skipped = 0;
        DB::transaction(function () use ($groups, &$records, &$skipped) {
            foreach ($groups as $g) {
                $all = collect(array_merge($g['in'], $g['out'], $g['any']))->sortBy(fn ($t) => $t->getTimestamp())->values();
                $in = $g['in'] ? collect($g['in'])->min() : $all->first();
                $out = $g['out'] ? collect($g['out'])->max() : ($all->count() > 1 ? $all->last() : null);
                if ($out && $in && $out->lessThanOrEqualTo($in)) {
                    $out = null;
                }
                $record = AttendanceRecord::query()->where('employee_id', $g['employee']->id)->whereDate('work_date', $g['date'])->lockForUpdate()->first();
                if ($record && in_array($record->source, ['manual', 'regularized'], true)) {
                    $skipped++;

                    continue;
                }
                $record ??= new AttendanceRecord(['employee_id' => $g['employee']->id, 'work_date' => $g['date']]);
                $record->check_in_at = $record->check_in_at && $record->check_in_at->lessThan($in) ? $record->check_in_at : $in;
                if ($out) {
                    $record->check_out_at = $record->check_out_at && $record->check_out_at->greaterThan($out) ? $record->check_out_at : $out;
                    $record->check_out_method = 'biometric';
                }
                $record->check_in_method = 'biometric';
                $record->source = 'biometric';
                $this->attendance->compute($record, $g['employee']);
                $record->save();
                $records++;
            }
        });

        $import = AttendanceImport::create(['user_id' => $user->id, 'file_name' => mb_substr($fileName, 0, 190), 'rows' => count($rows), 'records' => $records,
            'skipped' => $skipped, 'errors' => array_slice($errors, 0, 200)]);
        $this->audit->log('attendance.biometric_import', $import, new: ['records' => $records, 'skipped' => $skipped, 'errors' => count($errors)]);

        return $import;
    }
}
