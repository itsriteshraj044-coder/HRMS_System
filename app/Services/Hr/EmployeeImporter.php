<?php

namespace App\Services\Hr;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Services\Billing\Entitlements;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * All-or-nothing CSV import. Every row is validated first; nothing is
 * written unless the whole file is valid. Departments, designations and
 * branches are matched by name or code; managers by employee code (an
 * earlier row in the same file may be the manager).
 */
class EmployeeImporter
{
    public const COLUMNS = ['employee_code', 'first_name', 'last_name', 'work_email', 'phone', 'date_of_joining', 'employment_type', 'status', 'department', 'designation', 'branch', 'manager_code'];

    public const MAX_ROWS = 2000;

    public function __construct(
        private readonly EmployeeService $employees,
        private readonly Entitlements $entitlements,
        private readonly TenantContext $context,
    ) {}

    /** Neutralise spreadsheet formula injection on export. */
    public static function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** @return array{created:int,errors:list<string>} */
    /** @return list<list<string>> raw rows (header first) from a CSV or XLSX file */
    public static function readRows(string $path, string $format = 'csv'): array
    {
        if ($format === 'xlsx') {
            return \App\Support\Spreadsheet\Xlsx::read($path);
        }
        $out = [];
        $handle = fopen($path, 'r');
        while (($line = fgetcsv($handle)) !== false) {
            $out[] = array_map('strval', $line);
        }
        fclose($handle);

        return $out;
    }

    public function import(string $path, string $format = 'csv'): array
    {
        try {
            $all = self::readRows($path, $format);
        } catch (\RuntimeException) {
            return ['created' => 0, 'errors' => [__('employees.import_errors.unreadable')]];
        }
        $header = array_shift($all);
        if (! $header) {
            return ['created' => 0, 'errors' => [__('employees.import_errors.empty')]];
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $missing = array_diff(['first_name', 'date_of_joining'], $header);
        if ($missing !== []) {
            return ['created' => 0, 'errors' => [__('employees.import_errors.missing_columns', ['columns' => implode(', ', $missing)])]];
        }

        $rows = [];
        foreach ($all as $line) {
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($line, 0, count($header)), count($header), ''));
            if (count($rows) > self::MAX_ROWS) {
                return ['created' => 0, 'errors' => [__('employees.import_errors.too_many', ['max' => self::MAX_ROWS])]];
            }
        }

        $lookup = fn (string $model) => $model::query()->get(['id', 'name', 'code'])
            ->flatMap(fn ($r) => [mb_strtolower($r->name) => $r->id, mb_strtolower($r->code) => $r->id]);
        $departments = $lookup(Department::class);
        $designations = $lookup(Designation::class);
        $branches = $lookup(Branch::class);
        $existingCodes = Employee::query()->pluck('id', 'employee_code')->mapWithKeys(fn ($id, $c) => [mb_strtolower($c) => $id]);
        $existingEmails = Employee::query()->whereNotNull('work_email')->pluck('work_email')->map(fn ($e) => mb_strtolower($e))->flip();

        $errors = [];
        $prepared = [];
        $fileCodes = [];
        $fileEmails = [];
        foreach ($rows as $i => $row) {
            $n = $i + 2; // spreadsheet line number
            $row = array_map(fn ($v) => trim((string) $v), $row);
            $v = Validator::make($row, [
                'employee_code' => ['nullable', 'max:40', 'regex:/^[A-Za-z0-9_.\/-]+$/'],
                'first_name' => ['required', 'max:100'],
                'last_name' => ['nullable', 'max:100'],
                'work_email' => ['nullable', 'email', 'max:190'],
                'phone' => ['nullable', 'max:32'],
                'date_of_joining' => ['required', 'date'],
                'employment_type' => ['nullable', 'in:'.implode(',', Employee::EMPLOYMENT_TYPES)],
                'status' => ['nullable', 'in:probation,active'],
            ]);
            foreach ($v->errors()->all() as $msg) {
                $errors[] = __('employees.import_errors.row', ['line' => $n, 'message' => $msg]);
            }

            $code = mb_strtolower($row['employee_code'] ?? '');
            if ($code !== '' && (isset($existingCodes[$code]) || isset($fileCodes[$code]))) {
                $errors[] = __('employees.import_errors.row', ['line' => $n, 'message' => __('employees.errors.code_taken')]);
            }
            $email = mb_strtolower($row['work_email'] ?? '');
            if ($email !== '' && (isset($existingEmails[$email]) || isset($fileEmails[$email]))) {
                $errors[] = __('employees.import_errors.row', ['line' => $n, 'message' => __('employees.import_errors.email_taken')]);
            }
            $resolve = function (string $col, $map) use ($row, $n, &$errors) {
                $val = mb_strtolower($row[$col] ?? '');
                if ($val === '') {
                    return null;
                }
                if (! isset($map[$val])) {
                    $errors[] = __('employees.import_errors.row', ['line' => $n, 'message' => __('employees.import_errors.unknown', ['column' => $col, 'value' => $row[$col]])]);

                    return null;
                }

                return $map[$val];
            };
            $manager = mb_strtolower($row['manager_code'] ?? '');
            if ($manager !== '' && ! isset($existingCodes[$manager]) && ! isset($fileCodes[$manager])) {
                $errors[] = __('employees.import_errors.row', ['line' => $n, 'message' => __('employees.import_errors.unknown', ['column' => 'manager_code', 'value' => $row['manager_code']])]);
            }

            if ($code !== '') {
                $fileCodes[$code] = true;
            }
            if ($email !== '') {
                $fileEmails[$email] = true;
            }
            $prepared[] = [
                'code' => $row['employee_code'] ?? '',
                'manager' => $manager,
                'data' => [
                    'first_name' => $row['first_name'] ?? '',
                    'last_name' => ($row['last_name'] ?? '') ?: null,
                    'work_email' => $email ?: null,
                    'phone' => ($row['phone'] ?? '') ?: null,
                    'date_of_joining' => ! empty($row['date_of_joining']) && strtotime($row['date_of_joining']) ? Carbon::parse($row['date_of_joining'])->toDateString() : null,
                    'employment_type' => ($row['employment_type'] ?? '') ?: 'full_time',
                    'status' => ($row['status'] ?? '') ?: 'active',
                    'department_id' => $resolve('department', $departments),
                    'designation_id' => $resolve('designation', $designations),
                    'branch_id' => $resolve('branch', $branches),
                ],
            ];
        }

        if ($errors === [] && ! $this->entitlements->canAdd($this->context->get(), 'max_employees', count($prepared))) {
            $errors[] = __('billing.limits.exceeded', ['limit' => __('billing.limits.max_employees'), 'max' => $this->entitlements->limit($this->context->get(), 'max_employees')]);
        }
        if ($errors !== []) {
            return ['created' => 0, 'errors' => array_slice($errors, 0, 100)];
        }

        try {
            DB::transaction(function () use ($prepared) {
                $created = [];
                foreach ($prepared as $p) {
                    $e = $this->employees->create($p['data'], $p['code'] ?: null);
                    $created[mb_strtolower($e->employee_code)] = [$e, $p['manager']];
                }
                $codes = Employee::query()->pluck('id', 'employee_code')->mapWithKeys(fn ($id, $c) => [mb_strtolower($c) => $id]);
                foreach ($created as [$e, $manager]) {
                    if ($manager !== '' && isset($codes[$manager]) && $codes[$manager] !== $e->id) {
                        $e->forceFill(['reporting_manager_id' => $codes[$manager]])->save();
                    }
                }
            });
        } catch (ValidationException $e) {
            return ['created' => 0, 'errors' => $e->validator->errors()->all()];
        }

        return ['created' => count($prepared), 'errors' => []];
    }
}
