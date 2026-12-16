<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCentre;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Grade;
use App\Models\TenantSetting;
use App\Services\Access\RecordScope;
use App\Services\Hr\EmployeeImporter;
use App\Services\Hr\EmployeeService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employees,
        private readonly RecordScope $scope,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'integer'],
            'branch' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in([...Employee::STATUSES, 'current', 'exited'])],
            'type' => ['nullable', Rule::in(Employee::EMPLOYMENT_TYPES)],
        ]);
        $status = $f['status'] ?? 'current';

        $query = $this->scope->applyToEmployees(Employee::query(), $request->user(), 'employees.view')
            ->with(['department:id,name', 'designation:id,name', 'branch:id,name', 'manager:id,display_name'])
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('display_name', 'like', $like)->orWhere('employee_code', 'like', $like)->orWhere('work_email', 'like', $like));
            })
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department_id', $d))
            ->when($f['branch'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('employment_type', $t))
            ->when($status === 'current', fn ($q) => $q->whereIn('status', Employee::CURRENT))
            ->when($status === 'exited', fn ($q) => $q->whereIn('status', Employee::EXITED))
            ->when(! in_array($status, ['current', 'exited'], true), fn ($q) => $q->where('status', $status));

        return view('tenant.employees.index', [
            'employees' => $query->orderBy('display_name')->paginate(25)->withQueryString(),
            'filters' => $f + ['status' => $status],
            'departments' => Department::query()->orderBy('name')->pluck('name', 'id'),
            'branches' => Branch::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return view('tenant.employees.form', $this->formData(new Employee(['date_of_joining' => now()->toDateString(), 'status' => 'probation'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $code = $data['employee_code'] ?? null;
        unset($data['employee_code']);
        $employee = $this->employees->create($data, $code);
        app(\App\Services\Customisation\CustomFieldService::class)->save('employee', $employee->id, (array) $request->input('custom', []));
        if ($request->hasFile('photo')) {
            $this->employees->setPhoto($employee, $request->file('photo'));
        }

        return redirect()->route('tenant.employees.show', $employee)->with('status', __('employees.created'));
    }

    public function show(Request $request, Employee $employee): View
    {
        $this->authorizeRecord($request, $employee, 'employees.view');
        $employee->load(['department', 'designation', 'branch', 'grade', 'costCentre', 'legalEntity', 'businessUnit', 'educations', 'experiences', 'manager', 'reports' => fn ($q) => $q->current(), 'user']);
        $canSensitive = Gate::allows('employees.sensitive') && $this->scope->canSeeEmployee($request->user(), 'employees.sensitive', $employee);
        $isSelf = $employee->user_id === $request->user()->id;

        return view('tenant.employees.show', [
            'employee' => $employee,
            'histories' => $employee->histories()->limit(50)->get(),
            'lookups' => $this->lookupNames(),
            'canSensitive' => $canSensitive || $isSelf,
            'canEdit' => Gate::allows('employees.update') && $this->scope->canSeeEmployee($request->user(), 'employees.update', $employee),
            'customFields' => app(\App\Services\Customisation\CustomFieldService::class)->fields('employee')
                ->when($isSelf && ! Gate::allows('employees.update'), fn ($c) => $c->where('visible_to_employee', true)),
            'customValues' => app(\App\Services\Customisation\CustomFieldService::class)->values('employee', $employee->id),
        ]);
    }

    public function edit(Request $request, Employee $employee): View
    {
        $this->authorizeRecord($request, $employee, 'employees.update');

        return view('tenant.employees.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeRecord($request, $employee, 'employees.update');
        $data = $this->validated($request, $employee);
        unset($data['employee_code']);
        // Sensitive fields: only with employees.sensitive, and blank inputs keep the stored value.
        foreach (Employee::SENSITIVE as $field) {
            if (! Gate::allows('employees.sensitive') || ($data[$field] ?? '') === '') {
                unset($data[$field]);
            }
        }
        $this->employees->update($employee, $data, $request->input('effective_date'), $request->input('remarks'));
        app(\App\Services\Customisation\CustomFieldService::class)->save('employee', $employee->id, (array) $request->input('custom', []));
        if ($request->hasFile('photo')) {
            $this->employees->setPhoto($employee, $request->file('photo'));
        }

        return redirect()->route('tenant.employees.show', $employee)->with('status', __('employees.updated'));
    }

    public function lifecycle(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeRecord($request, $employee, 'employees.update');
        $v = $request->validate([
            'action' => ['required', Rule::in(['confirm', 'notice', 'exit', 'rehire'])],
            'date' => ['required', 'date'],
            'exit_date' => ['nullable', 'required_if:action,notice', 'date', 'after_or_equal:date'],
            'exit_status' => ['nullable', 'required_if:action,exit', Rule::in(Employee::EXITED)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        match ($v['action']) {
            'confirm' => $this->employees->confirm($employee, $v['date']),
            'notice' => $this->employees->startNotice($employee, $v['date'], $v['exit_date'], $v['reason'] ?? null),
            'exit' => $this->employees->exit($employee, $v['exit_status'], $v['date'], $v['reason'] ?? null, $request->user()),
            'rehire' => $this->employees->rehire($employee, $v['date']),
        };

        return back()->with('status', __('employees.lifecycle_done.'.$v['action']));
    }

    public function invite(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeRecord($request, $employee, 'employees.update');
        $v = $request->validate(['password' => ['nullable', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()]]);
        $this->employees->invite($employee, $request->user(), password: $v['password'] ?? null);

        return back()->with('status', __('employees.invited'));
    }

    public function destroy(Request $request, Employee $employee): RedirectResponse
    {
        $request->validate(['confirm' => ['required', Rule::in([$employee->employee_code])]], ['confirm.in' => __('employees.errors.confirm_code')]);
        $this->employees->delete($employee);

        return redirect()->route('tenant.employees.index')->with('status', __('employees.deleted'));
    }

    public function photo(Request $request, Employee $employee): Response
    {
        $this->authorizeRecord($request, $employee, 'employees.view');
        $path = $employee->photo_path;
        abort_unless($path && TenantStorage::owns($this->context->get(), $path) && TenantStorage::disk()->exists($path), 404);

        return response(TenantStorage::disk()->get($path), 200, [
            'Content-Type' => TenantStorage::disk()->mimeType($path) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        $query = $this->scope->applyToEmployees(Employee::query(), $request->user(), 'employees.view')
            ->with(['department:id,name', 'designation:id,name', 'branch:id,name', 'manager:id,employee_code'])->orderBy('employee_code');
        $this->audit('employee.exported');

        $tenant = $this->context->get();
        $row = fn ($e) => [
            $e->employee_code, $e->first_name, $e->last_name, $e->work_email, $e->phone,
            $e->date_of_joining?->toDateString(), $e->employment_type, $e->status,
            $e->department?->name, $e->designation?->name, $e->branch?->name, $e->manager?->employee_code,
        ];
        if ($request->query('format') === 'xlsx') {
            $rows = [EmployeeImporter::COLUMNS];
            foreach ($query->limit(\App\Support\Spreadsheet\Xlsx::MAX_ROWS)->get() as $e) {
                $rows[] = array_map(fn ($v) => (string) $v, $row($e));
            }

            return response(\App\Support\Spreadsheet\Xlsx::write($rows, 'Employees'), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="employees-'.now()->format('Ymd').'.xlsx"',
            ]);
        }

        // The stream runs after the middleware stack has finished, so re-enter the tenant context.
        return response()->streamDownload(fn () => $this->context->runAs($tenant, function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, EmployeeImporter::COLUMNS);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $e) {
                    fputcsv($out, array_map([EmployeeImporter::class, 'csvSafe'], [
                        $e->employee_code, $e->first_name, $e->last_name, $e->work_email, $e->phone,
                        $e->date_of_joining?->toDateString(), $e->employment_type, $e->status,
                        $e->department?->name, $e->designation?->name, $e->branch?->name, $e->manager?->employee_code,
                    ]));
                }
            });
            fclose($out);
        }), 'employees-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importForm(): View
    {
        return view('tenant.employees.import', ['columns' => EmployeeImporter::COLUMNS]);
    }

    public function import(Request $request, EmployeeImporter $importer): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:4096']]);
        $file = $request->file('file');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        $ext = strtolower($file->getClientOriginalExtension());
        $format = match (true) {
            $ext === 'xlsx' && in_array($mime, ['application/zip', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true) => 'xlsx',
            in_array($mime, ['text/plain', 'text/csv', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'], true) => 'csv',
            default => null,
        };
        if ($format === null) {
            return back()->withErrors(['file' => __('employees.import_errors.format')]);
        }
        $result = $importer->import($file->getRealPath(), $format);
        if ($result['errors'] !== []) {
            return back()->with('import_errors', $result['errors']);
        }

        return redirect()->route('tenant.employees.index')->with('status', __('employees.imported', ['count' => $result['created']]));
    }

    public function chart(Request $request): View
    {
        $visible = $this->scope->visibleEmployeeIds($request->user(), 'employees.view');
        $all = Employee::query()->current()->with('designation:id,name')
            ->when($visible !== null, fn ($q) => $q->whereIn('id', $visible ?: [0]))
            ->orderBy('display_name')->get(['id', 'public_id', 'first_name', 'last_name', 'display_name', 'designation_id', 'reporting_manager_id', 'photo_path']);
        $ids = $all->pluck('id')->flip();
        // Roots: no manager, or manager not visible to this user.
        $byManager = $all->groupBy(fn ($e) => $e->reporting_manager_id && $ids->has($e->reporting_manager_id) ? $e->reporting_manager_id : 0);

        return view('tenant.employees.chart', ['byManager' => $byManager, 'total' => $all->count()]);
    }

    private function authorizeRecord(Request $request, Employee $employee, string $permission): void
    {
        abort_unless($this->scope->canSeeEmployee($request->user(), $permission, $employee), 403);
    }

    private function audit(string $event): void
    {
        app(\App\Services\Audit\AuditLogger::class)->log($event, $this->context->get());
    }

    private function lookupNames(): array
    {
        return [
            'branch_id' => Branch::query()->pluck('name', 'id'),
            'department_id' => Department::query()->pluck('name', 'id'),
            'designation_id' => Designation::query()->pluck('name', 'id'),
            'grade_id' => Grade::query()->pluck('name', 'id'),
            'cost_centre_id' => CostCentre::query()->pluck('name', 'id'),
            'legal_entity_id' => \App\Models\LegalEntity::query()->pluck('name', 'id'),
            'business_unit_id' => \App\Models\BusinessUnit::query()->pluck('name', 'id'),
            'reporting_manager_id' => Employee::query()->pluck('display_name', 'id'),
        ];
    }

    private function formData(Employee $employee): array
    {
        return [
            'employee' => $employee,
            'branches' => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'grades' => Grade::query()->where('is_active', true)->orderBy('rank')->pluck('name', 'id')->all(),
            'costCentres' => CostCentre::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'legalEntities' => \App\Models\LegalEntity::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'businessUnits' => \App\Models\BusinessUnit::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'managers' => Employee::query()->current()->when($employee->exists, fn ($q) => $q->whereKeyNot($employee->id))->orderBy('display_name')->get(['id', 'display_name', 'employee_code'])
                ->mapWithKeys(fn ($m) => [$m->id => $m->display_name.' ('.$m->employee_code.')'])->all(),
            'categories' => (array) (TenantSetting::query()->where('group', 'employees')->where('key', 'categories')->value('value') ?? []),
            'canSensitive' => Gate::allows('employees.sensitive'),
            'customFields' => app(\App\Services\Customisation\CustomFieldService::class)->fields('employee'),
            'customValues' => $employee->exists ? app(\App\Services\Customisation\CustomFieldService::class)->values('employee', $employee->id) : [],
        ];
    }

    private function validated(Request $request, ?Employee $employee): array
    {
        $tid = $this->context->id();
        $exists = fn (string $t) => Rule::exists($t, 'id')->where('tenant_id', $tid);

        $v = $request->validate([
            'employee_code' => $employee ? ['prohibited'] : ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.\/-]+$/'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'work_email' => ['nullable', 'email', 'max:190', Rule::unique('employees', 'work_email')->where('tenant_id', $tid)->ignore($employee?->id)],
            'personal_email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]+$/'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::in(Employee::GENDERS)],
            'marital_status' => ['nullable', Rule::in(Employee::MARITAL)],
            'nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'national_id' => ['nullable', 'string', 'max:64'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 -]+$/'],
            'bank_routing_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9 -]+$/'],
            'current_address' => ['nullable', 'string', 'max:1000'],
            'permanent_address' => ['nullable', 'string', 'max:1000'],
            'emergency_contacts' => ['nullable', 'array', 'max:3'],
            'emergency_contacts.*.name' => ['nullable', 'string', 'max:120'],
            'emergency_contacts.*.relation' => ['nullable', 'string', 'max:60'],
            'emergency_contacts.*.phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +().-]*$/'],
            'employment_type' => ['required', Rule::in(Employee::EMPLOYMENT_TYPES)],
            'category' => ['nullable', 'string', 'max:60'],
            'status' => $employee ? ['prohibited'] : ['required', Rule::in(['probation', 'active'])],
            'date_of_joining' => ['required', 'date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:date_of_joining'],
            'branch_id' => ['nullable', $exists('branches')],
            'department_id' => ['nullable', $exists('departments')],
            'designation_id' => ['nullable', $exists('designations')],
            'grade_id' => ['nullable', $exists('grades')],
            'cost_centre_id' => ['nullable', $exists('cost_centres')],
            'legal_entity_id' => ['nullable', $exists('legal_entities')],
            'business_unit_id' => ['nullable', $exists('business_units')],
            'reporting_manager_id' => ['nullable', $exists('employees')],
            'work_location' => ['nullable', 'string', 'max:120'],
            'photo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'effective_date' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ] + app(\App\Services\Customisation\CustomFieldService::class)->rules('employee'));

        unset($v['photo'], $v['effective_date'], $v['remarks'], $v['custom']);
        if (isset($v['nationality'])) {
            $v['nationality'] = strtoupper($v['nationality']);
        }
        if (isset($v['emergency_contacts'])) {
            $v['emergency_contacts'] = array_values(array_filter($v['emergency_contacts'], fn ($c) => ! empty($c['name']) || ! empty($c['phone'])));
        }

        return $v;
    }
}
