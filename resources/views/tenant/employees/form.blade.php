@php $editing = $employee->exists; $f = fn ($k) => __('employees.fields.'.$k); @endphp
<x-layouts.tenant :title="$editing ? __('employees.edit') : __('employees.new')">
    <x-ui.page-header :title="$editing ? __('employees.edit').': '.$employee->display_name : __('employees.new')" />
    @error('limit')<div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div>@enderror

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('tenant.employees.update', $employee) : route('tenant.employees.store') }}" class="space-y-6" novalidate>
        @csrf @if ($editing) @method('PUT') @endif

        <section class="card grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ __('employees.sections.basic') }}</h2>
            @unless ($editing)
                <x-ui.input name="employee_code" :label="$f('employee_code')" :hint="__('employees.fields.employee_code_help')" />
            @endunless
            <x-ui.input name="first_name" :label="$f('first_name')" :value="$employee->first_name" required autocomplete="off" />
            <x-ui.input name="middle_name" :label="$f('middle_name')" :value="$employee->middle_name" />
            <x-ui.input name="last_name" :label="$f('last_name')" :value="$employee->last_name" />
            <x-ui.input name="work_email" type="email" :label="$f('work_email')" :value="$employee->work_email" />
            <x-ui.input name="phone" type="tel" :label="$f('phone')" :value="$employee->phone" />
            <div class="space-y-1.5">
                <label for="f-photo" class="label">{{ $f('photo') }}</label>
                <input id="f-photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp" class="field py-1.5">
                @error('photo')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ __('employees.sections.job') }}</h2>
            <x-ui.select name="employment_type" :label="$f('employment_type')" :value="$employee->employment_type" :options="collect(\App\Models\Employee::EMPLOYMENT_TYPES)->mapWithKeys(fn ($t) => [$t => __('employees.types.'.$t)])->all()" />
            @unless ($editing)
                <x-ui.select name="status" :label="$f('status')" :value="$employee->status" :options="['probation' => __('employees.statuses.probation'), 'active' => __('employees.statuses.active')]" />
            @endunless
            @if ($categories)
                <x-ui.select name="category" :label="$f('category')" :value="$employee->category" :placeholder="'—'" :options="collect($categories)->mapWithKeys(fn ($c) => [$c => $c])->all()" />
            @endif
            <x-ui.input name="date_of_joining" type="date" :label="$f('date_of_joining')" :value="$employee->date_of_joining?->toDateString()" required />
            <x-ui.input name="probation_end_date" type="date" :label="$f('probation_end_date')" :value="$employee->probation_end_date?->toDateString()" />
            <x-ui.select name="branch_id" :label="$f('branch_id')" :value="$employee->branch_id" :options="$branches" :placeholder="'—'" />
            <x-ui.select name="department_id" :label="$f('department_id')" :value="$employee->department_id" :options="$departments" :placeholder="'—'" />
            <x-ui.select name="designation_id" :label="$f('designation_id')" :value="$employee->designation_id" :options="$designations" :placeholder="'—'" />
            <x-ui.select name="grade_id" :label="$f('grade_id')" :value="$employee->grade_id" :options="$grades" :placeholder="'—'" />
            <x-ui.select name="cost_centre_id" :label="$f('cost_centre_id')" :value="$employee->cost_centre_id" :options="$costCentres" :placeholder="'—'" />
            @if ($legalEntities)<x-ui.select name="legal_entity_id" :label="$f('legal_entity_id')" :value="$employee->legal_entity_id" :options="$legalEntities" :placeholder="'—'" />@endif
            @if ($businessUnits)<x-ui.select name="business_unit_id" :label="$f('business_unit_id')" :value="$employee->business_unit_id" :options="$businessUnits" :placeholder="'—'" />@endif
            <x-ui.select name="reporting_manager_id" :label="$f('reporting_manager_id')" :value="$employee->reporting_manager_id" :options="$managers" :placeholder="'—'" />
            <x-ui.input name="work_location" :label="$f('work_location')" :value="$employee->work_location" />
            @if ($editing)
                <x-ui.input name="effective_date" type="date" :label="$f('effective_date')" :value="now()->toDateString()" />
                <x-ui.input name="remarks" :label="$f('remarks')" class="sm:col-span-2" />
            @endif
        </section>

        <section class="card grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3">
            <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ __('employees.sections.personal') }}</h2>
            <x-ui.input name="date_of_birth" type="date" :label="$f('date_of_birth')" :value="$employee->date_of_birth?->toDateString()" />
            <x-ui.select name="gender" :label="$f('gender')" :value="$employee->gender" :placeholder="'—'" :options="collect(\App\Models\Employee::GENDERS)->mapWithKeys(fn ($g) => [$g => __('employees.genders.'.$g)])->all()" />
            <x-ui.select name="marital_status" :label="$f('marital_status')" :value="$employee->marital_status" :placeholder="'—'" :options="collect(\App\Models\Employee::MARITAL)->mapWithKeys(fn ($g) => [$g => __('employees.marital.'.$g)])->all()" />
            <x-ui.input name="nationality" maxlength="2" :label="$f('nationality')" :value="$employee->nationality" />
            <x-ui.select name="blood_group" :label="$f('blood_group')" :value="$employee->blood_group" :placeholder="'—'" :options="collect(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])->mapWithKeys(fn ($b) => [$b => $b])->all()" />
            <x-ui.input name="personal_email" type="email" :label="$f('personal_email')" :value="$employee->personal_email" />
            <x-ui.textarea name="current_address" :label="$f('current_address')" :value="$employee->current_address" rows="2" />
            <x-ui.textarea name="permanent_address" :label="$f('permanent_address')" :value="$employee->permanent_address" rows="2" />
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('employees.sections.emergency') }}</h2>
            @php $contacts = old('emergency_contacts', $employee->emergency_contacts ?? []); @endphp
            <div class="mt-4 space-y-3">
                @for ($i = 0; $i < 2; $i++)
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-ui.input :name="'emergency_contacts['.$i.'][name]'" :label="$f('contact_name')" :value="$contacts[$i]['name'] ?? null" />
                        <x-ui.input :name="'emergency_contacts['.$i.'][relation]'" :label="$f('contact_relation')" :value="$contacts[$i]['relation'] ?? null" />
                        <x-ui.input :name="'emergency_contacts['.$i.'][phone]'" type="tel" :label="$f('contact_phone')" :value="$contacts[$i]['phone'] ?? null" />
                    </div>
                @endfor
            </div>
        </section>

        @if ($canSensitive)
            <section class="card grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-3">
                    <h2 class="font-semibold">{{ __('employees.sections.sensitive') }}</h2>
                    @if ($editing)<p class="mt-1 text-xs text-ink-subtle">{{ __('employees.sensitive_help') }}</p>@endif
                </div>
                @foreach (\App\Models\Employee::SENSITIVE as $field)
                    <x-ui.input :name="$field" :label="$f($field)" autocomplete="off" :placeholder="$editing ? \App\Models\Employee::mask($employee->{$field}) : ''" />
                @endforeach
            </section>
        @endif

        @if ($customFields->isNotEmpty())
            <section class="card grid gap-4 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <h2 class="font-semibold sm:col-span-2 lg:col-span-3">{{ __('custom_fields.section') }}</h2>
                @foreach ($customFields as $cf)
                    @php $val = old('custom.'.$cf->key, $customValues[$cf->key] ?? null); @endphp
                    @switch($cf->type)
                        @case('textarea')
                            <div class="sm:col-span-2 lg:col-span-3"><x-ui.textarea :name="'custom['.$cf->key.']'" :label="$cf->label" :value="$val" :hint="$cf->help" :required="$cf->is_required" rows="3" /></div>
                            @break
                        @case('select')
                            <x-ui.select :name="'custom['.$cf->key.']'" :label="$cf->label" :options="array_combine($cf->options ?? [], $cf->options ?? [])" :value="$val" placeholder="—" :hint="$cf->help" :required="$cf->is_required" />
                            @break
                        @case('checkbox')
                            <label class="flex items-center gap-2 pt-6 text-sm"><input type="hidden" name="custom[{{ $cf->key }}]" value="0"><input type="checkbox" name="custom[{{ $cf->key }}]" value="1" @checked($val === '1' || $val === true) class="accent-[var(--brand-primary)]"> {{ $cf->label }}</label>
                            @break
                        @default
                            <x-ui.input :name="'custom['.$cf->key.']'" :type="$cf->type === 'number' ? 'text' : $cf->type" :inputmode="$cf->type === 'number' ? 'decimal' : null" :label="$cf->label" :value="$val" :hint="$cf->help" :required="$cf->is_required" />
                    @endswitch
                @endforeach
            </section>
        @endif

        <div class="flex gap-3">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ $editing ? route('tenant.employees.show', $employee) : route('tenant.employees.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
