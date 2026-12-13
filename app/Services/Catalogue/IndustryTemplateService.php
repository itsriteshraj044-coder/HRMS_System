<?php

namespace App\Services\Catalogue;

use App\Models\Industry;
use App\Models\Module;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Create / edit / duplicate / retire industry templates.
 *
 * The config payload is validated against a strict schema so a template can
 * never break provisioning. Templates in use by tenants can't be deleted
 * (tenants hold their own snapshot anyway; the link is informational).
 */
class IndustryTemplateService
{
    public const LIST_KEYS = ['departments', 'designations', 'employee_categories', 'document_requirements', 'dashboard_widgets', 'reports'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string,mixed> normalised config */
    public function validateConfig(array $config): array
    {
        $modules = Module::query()->pluck('key')->all();
        $roleKeys = array_keys((require database_path('data/roles.php'))['tenant']);
        $fieldTypes = ['text', 'number', 'email', 'phone', 'date', 'time', 'dropdown', 'multi_select', 'checkbox', 'radio', 'textarea', 'file', 'url', 'currency', 'employee_reference'];

        $validator = Validator::make($config, [
            'recommended_modules' => ['present', 'array'],
            'recommended_modules.*' => ['string', Rule::in($modules)],
            'departments' => ['present', 'array', 'max:100'],
            'designations' => ['present', 'array', 'max:200'],
            'employee_categories' => ['present', 'array', 'max:50'],
            'document_requirements' => ['present', 'array', 'max:100'],
            'dashboard_widgets' => ['present', 'array', 'max:50'],
            'reports' => ['present', 'array', 'max:100'],
            'departments.*' => ['string', 'max:100'],
            'designations.*' => ['string', 'max:100'],
            'employee_categories.*' => ['string', 'max:60'],
            'document_requirements.*' => ['string', 'max:120'],
            'dashboard_widgets.*' => ['string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'reports.*' => ['string', 'max:60', 'regex:/^[a-z0-9_]+$/'],

            'leave_categories' => ['present', 'array', 'max:40'],
            'leave_categories.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', 'distinct'],
            'leave_categories.*.name' => ['required', 'string', 'max:80'],
            'leave_categories.*.days_per_year' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'leave_categories.*.paid' => ['required', 'boolean'],
            'leave_categories.*.carry_forward' => ['sometimes', 'boolean'],

            'attendance_rules' => ['present', 'array'],
            'attendance_rules.grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'attendance_rules.full_day_hours' => ['required', 'numeric', 'min:1', 'max:24'],
            'attendance_rules.half_day_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'attendance_rules.overtime_enabled' => ['required', 'boolean'],
            'attendance_rules.geofence_recommended' => ['required', 'boolean'],
            'attendance_rules.methods' => ['required', 'array'],
            'attendance_rules.methods.*' => [Rule::in(['web', 'mobile', 'qr', 'biometric_import', 'manual'])],
            'attendance_rules.flexible_hours' => ['sometimes', 'boolean'],

            'shift_structures' => ['present', 'array', 'max:20'],
            'shift_structures.*.name' => ['required', 'string', 'max:60'],
            'shift_structures.*.start' => ['required', 'date_format:H:i'],
            'shift_structures.*.end' => ['required', 'date_format:H:i'],
            'shift_structures.*.crosses_midnight' => ['required', 'boolean'],
            'shift_structures.*.flexible' => ['sometimes', 'boolean'],
            'shift_structures.*.core_hours' => ['sometimes', 'array', 'size:2'],
            'shift_structures.*.core_hours.*' => ['date_format:H:i'],
            'shift_structures.*.breaks' => ['sometimes', 'array', 'max:6'],
            'shift_structures.*.breaks.*' => ['array', 'size:2'],
            'shift_structures.*.breaks.*.*' => ['date_format:H:i'],

            'approval_workflows' => ['present', 'array'],
            'approval_workflows.*' => ['array', 'min:1', 'max:6'],
            'approval_workflows.*.*' => ['string', Rule::in($roleKeys)],

            'custom_employee_fields' => ['present', 'array', 'max:60'],
            'custom_employee_fields.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', 'distinct'],
            'custom_employee_fields.*.label' => ['required', 'string', 'max:80'],
            'custom_employee_fields.*.type' => ['required', Rule::in($fieldTypes)],
            'custom_employee_fields.*.required' => ['sometimes', 'boolean'],
            'custom_employee_fields.*.options' => ['sometimes', 'array', 'max:100'],
            'custom_employee_fields.*.options.*' => ['string', 'max:80'],

            'terminology' => ['present', 'array'],
            'terminology.*' => ['string', 'max:40'],
        ]);

        $data = $validator->validate();

        // Shift times must agree with the midnight flag.
        foreach ($data['shift_structures'] as $i => $shift) {
            $crosses = $shift['end'] <= $shift['start'];
            if ($crosses !== (bool) $shift['crosses_midnight']) {
                throw ValidationException::withMessages(["config.shift_structures.$i" => __('industries.errors.midnight', ['name' => $shift['name']])]);
            }
        }
        if ((float) $data['attendance_rules']['half_day_hours'] > (float) $data['attendance_rules']['full_day_hours']) {
            throw ValidationException::withMessages(['config.attendance_rules' => __('industries.errors.half_day')]);
        }

        foreach (self::LIST_KEYS as $key) {
            $data[$key] = array_values(array_unique(array_filter(array_map('trim', $data[$key]), fn ($v) => $v !== '')));
        }
        $data['recommended_modules'] = array_values(array_unique($data['recommended_modules']));

        return $data;
    }

    /** @param array{name:string,description?:?string,icon?:?string,config:array} $data */
    public function create(array $data, ?Industry $clonedFrom = null): Industry
    {
        $industry = Industry::query()->create([
            'key' => $this->uniqueKey($data['name']),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? 'building',
            'config' => $this->validateConfig($data['config']),
            'is_system' => false,
            'is_active' => true,
            'cloned_from_id' => $clonedFrom?->getKey(),
            'sort_order' => (int) Industry::query()->max('sort_order') + 1,
        ]);

        $this->audit->log($clonedFrom ? 'industry.duplicated' : 'industry.created', $industry, new: ['key' => $industry->key, 'from' => $clonedFrom?->key]);

        return $industry;
    }

    public function update(Industry $industry, array $data): Industry
    {
        $old = $industry->only(['name', 'description', 'icon', 'config', 'is_active']);
        $industry->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? $industry->icon,
            'config' => $this->validateConfig($data['config']),
            'is_active' => (bool) ($data['is_active'] ?? $industry->is_active),
        ]);
        $this->audit->log('industry.updated', $industry, old: $old, new: $industry->only(array_keys($old)));

        return $industry;
    }

    public function duplicate(Industry $source, string $name): Industry
    {
        return $this->create([
            'name' => $name,
            'description' => $source->description,
            'icon' => $source->icon,
            'config' => $source->config,
        ], $source);
    }

    public function delete(Industry $industry): void
    {
        if ($industry->is_system) {
            throw ValidationException::withMessages(['industry' => __('industries.errors.system_delete')]);
        }
        if ($industry->tenants()->exists()) {
            throw ValidationException::withMessages(['industry' => __('industries.errors.in_use')]);
        }
        $this->audit->log('industry.deleted', $industry, old: ['key' => $industry->key, 'name' => $industry->name]);
        $industry->delete();
    }

    private function uniqueKey(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'industry', 56, '');
        $key = $base;
        $i = 2;
        while (Industry::query()->where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }
}
