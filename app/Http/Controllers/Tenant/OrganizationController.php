<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CostCentre;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Grade;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\Entitlements;
use App\Services\Hr\HrPolicyApplier;
use App\Support\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Branches, departments, designations, grades and cost centres share one
 * controller and one set of views driven by the field definitions below.
 */
class OrganizationController extends Controller
{
    public const TYPES = [
        'branches' => Branch::class,
        'departments' => Department::class,
        'designations' => Designation::class,
        'grades' => Grade::class,
        'cost-centres' => CostCentre::class,
        'legal-entities' => \App\Models\LegalEntity::class,
        'business-units' => \App\Models\BusinessUnit::class,
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request, string $type = 'departments'): View
    {
        $model = $this->model($type);
        $records = $model::query()->withCount('employees')
            ->when($type === 'departments', fn ($q) => $q->with(['parent:id,name', 'head:id,display_name']))
            ->when($type === 'designations', fn ($q) => $q->with('department:id,name'))
            ->when($type === 'business-units', fn ($q) => $q->with('head:id,display_name'))
            ->orderBy($type === 'grades' ? 'rank' : 'name')
            ->get();

        return view('tenant.organization.index', [
            'type' => $type,
            'types' => array_keys(self::TYPES),
            'records' => $records,
            'columns' => $this->columns($type),
            'policyAvailable' => app(HrPolicyApplier::class)->pendingParts($this->context->get()) !== [],
        ]);
    }

    public function create(string $type): View
    {
        $model = $this->model($type);

        return view('tenant.organization.form', ['type' => $type, 'record' => new $model, 'fields' => $this->fields($type)]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $model = $this->model($type);
        if ($type === 'branches') {
            app(Entitlements::class)->assertCanAdd($this->context->get(), 'max_branches');
        }
        $record = new $model($this->validated($request, $type, null));
        $this->save($record, $type);
        $this->audit->log('organization.'.$type.'.created', $record, new: $record->only(['name', 'code']));

        return redirect()->route('tenant.organization.index', $type)->with('status', __('organization.saved'));
    }

    public function edit(string $type, int $id): View
    {
        return view('tenant.organization.form', ['type' => $type, 'record' => $this->find($type, $id), 'fields' => $this->fields($type)]);
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $record = $this->find($type, $id);
        $data = $this->validated($request, $type, $record);
        if ($type === 'departments' && ! empty($data['parent_id']) && in_array((int) $data['parent_id'], $record->descendantIdsWithSelf(), true)) {
            throw ValidationException::withMessages(['parent_id' => __('organization.errors.parent_cycle')]);
        }
        $old = $record->only(array_keys($data));
        $record->fill($data);
        $this->save($record, $type);
        $this->audit->log('organization.'.$type.'.updated', $record, old: $old, new: $record->only(array_keys($data)));

        return redirect()->route('tenant.organization.index', $type)->with('status', __('organization.saved'));
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $record = $this->find($type, $id);
        if ($record->employees()->exists()) {
            throw ValidationException::withMessages(['record' => __('organization.errors.in_use')]);
        }
        if ($type === 'departments' && $record->children()->exists()) {
            throw ValidationException::withMessages(['record' => __('organization.errors.has_children')]);
        }
        $this->audit->log('organization.'.$type.'.deleted', $record, old: $record->only(['name', 'code']));
        $record->delete();

        return redirect()->route('tenant.organization.index', $type)->with('status', __('organization.deleted'));
    }

    public function applyPolicy(HrPolicyApplier $applier): RedirectResponse
    {
        $result = $applier->apply($this->context->get());

        return back()->with('status', __('organization.policy_applied', ['count' => array_sum($result)]));
    }

    /** @return class-string<Model> */
    private function model(string $type): string
    {
        return self::TYPES[$type] ?? abort(404);
    }

    private function find(string $type, int $id): Model
    {
        return $this->model($type)::query()->findOrFail($id);
    }

    private function save(Model $record, string $type): void
    {
        if ($type === 'branches' && $record->is_head_office) {
            Branch::query()->whereKeyNot($record->id ?? 0)->update(['is_head_office' => false]);
        }
        $record->save();
    }

    /** @return array<string,string> column => label */
    private function columns(string $type): array
    {
        return match ($type) {
            'branches' => ['name' => 'name', 'code' => 'code', 'city' => 'city', 'country_code' => 'country'],
            'departments' => ['name' => 'name', 'code' => 'code', 'parent.name' => 'parent', 'head.display_name' => 'head'],
            'designations' => ['name' => 'name', 'code' => 'code', 'department.name' => 'department', 'level' => 'level'],
            'grades' => ['name' => 'name', 'code' => 'code', 'rank' => 'rank', 'salary_band' => 'salary_band'],
            'cost-centres' => ['name' => 'name', 'code' => 'code'],
            'legal-entities' => ['name' => 'name', 'code' => 'code', 'registration_number' => 'registration_number', 'country_code' => 'country'],
            'business-units' => ['name' => 'name', 'code' => 'code', 'head.display_name' => 'head'],
        };
    }

    /**
     * Field definitions: name => [type, options?]. Types: text, email, number,
     * select, textarea, checkbox, money.
     */
    public function fields(string $type): array
    {
        $base = ['name' => ['text'], 'code' => ['text']];
        $tail = ['is_active' => ['checkbox']];

        return match ($type) {
            'branches' => $base + [
                'city' => ['text'], 'country_code' => ['text'], 'timezone' => ['select', collect(\DateTimeZone::listIdentifiers())->mapWithKeys(fn ($t) => [$t => $t])->all()],
                'phone' => ['text'], 'email' => ['email'], 'address' => ['textarea'], 'is_head_office' => ['checkbox'],
            ] + $tail,
            'departments' => $base + [
                'parent_id' => ['select', Department::query()->orderBy('name')->pluck('name', 'id')->all()],
                'cost_centre_id' => ['select', CostCentre::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()],
                'head_employee_id' => ['select', Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all()],
            ] + $tail,
            'designations' => $base + [
                'department_id' => ['select', Department::query()->orderBy('name')->pluck('name', 'id')->all()],
                'level' => ['number'],
            ] + $tail,
            'grades' => $base + ['rank' => ['number'], 'currency' => ['text'], 'min_salary' => ['money'], 'max_salary' => ['money']] + $tail,
            'cost-centres' => $base + $tail,
            'legal-entities' => $base + ['registration_number' => ['text'], 'tax_id' => ['text'], 'country_code' => ['text'], 'address' => ['textarea']] + $tail,
            'business-units' => $base + ['head_employee_id' => ['select', Employee::query()->current()->orderBy('display_name')->pluck('display_name', 'id')->all()]] + $tail,
        };
    }

    private function validated(Request $request, string $type, ?Model $record): array
    {
        $table = (new (self::TYPES[$type]))->getTable();
        $unique = Rule::unique($table, 'code')->where('tenant_id', $this->context->id())->ignore($record?->id);
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/', $unique],
            'is_active' => ['nullable', 'boolean'],
        ];
        $exists = fn (string $t) => Rule::exists($t, 'id')->where('tenant_id', $this->context->id());

        $rules += match ($type) {
            'branches' => [
                'city' => ['nullable', 'string', 'max:120'], 'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
                'timezone' => ['nullable', 'timezone:all'], 'phone' => ['nullable', 'string', 'max:32'],
                'email' => ['nullable', 'email', 'max:190'], 'address' => ['nullable', 'string', 'max:1000'], 'is_head_office' => ['nullable', 'boolean'],
            ],
            'departments' => ['parent_id' => ['nullable', $exists('departments')], 'cost_centre_id' => ['nullable', $exists('cost_centres')], 'head_employee_id' => ['nullable', $exists('employees')]],
            'designations' => ['department_id' => ['nullable', $exists('departments')], 'level' => ['nullable', 'integer', 'min:0', 'max:100']],
            'legal-entities' => ['registration_number' => ['nullable', 'string', 'max:100'], 'tax_id' => ['nullable', 'string', 'max:100'], 'country_code' => ['nullable', 'string', 'size:2', 'alpha'], 'address' => ['nullable', 'string', 'max:1000']],
            'business-units' => ['head_employee_id' => ['nullable', $exists('employees')]],
            'grades' => ['rank' => ['nullable', 'integer', 'min:0', 'max:1000'], 'currency' => ['nullable', 'required_with:min_salary,max_salary', 'string', 'size:3', 'alpha'],
                'min_salary' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/'], 'max_salary' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,3})?$/']],
            default => [],
        };

        $v = $request->validate($rules);
        $data = collect($v)->except(['min_salary', 'max_salary'])->all();
        foreach (['is_active', 'is_head_office'] as $flag) {
            if (array_key_exists($flag, $this->fields($type))) {
                $data[$flag] = $request->boolean($flag);
            }
        }
        if (isset($data['country_code'])) {
            $data['country_code'] = strtoupper($data['country_code']);
        }
        if ($type === 'grades') {
            $cur = isset($v['currency']) ? strtoupper($v['currency']) : null;
            $data['currency'] = $cur;
            $data['min_salary_minor'] = $cur && ($v['min_salary'] ?? null) !== null ? Money::toMinor($v['min_salary'], $cur) : null;
            $data['max_salary_minor'] = $cur && ($v['max_salary'] ?? null) !== null ? Money::toMinor($v['max_salary'], $cur) : null;
            if ($data['min_salary_minor'] !== null && $data['max_salary_minor'] !== null && $data['min_salary_minor'] > $data['max_salary_minor']) {
                throw ValidationException::withMessages(['max_salary' => __('organization.errors.band')]);
            }
        }
        if ($type === 'departments' && $record !== null && (int) ($data['parent_id'] ?? 0) === $record->id) {
            throw ValidationException::withMessages(['parent_id' => __('organization.errors.parent_cycle')]);
        }

        return $data;
    }
}
