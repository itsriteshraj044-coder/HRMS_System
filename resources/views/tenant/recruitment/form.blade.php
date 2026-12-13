@php $editing = $opening->exists; $cur = $opening->currency; @endphp
<x-layouts.tenant :title="$editing ? __('recruitment.edit') : __('recruitment.new')">
    <x-ui.page-header :title="$editing ? __('recruitment.edit') : __('recruitment.new')" />
    <form method="POST" action="{{ $editing ? route('tenant.recruitment.openings.update', $opening) : route('tenant.recruitment.openings.store') }}" class="card grid gap-4 p-6 sm:grid-cols-2" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        @if ($opening->job_requisition_id)<input type="hidden" name="job_requisition_id" value="{{ $opening->job_requisition_id }}">@endif
        <div class="sm:col-span-2"><x-ui.input name="title" :label="__('recruitment.fields.title')" :value="old('title', $opening->title)" required /></div>
        <x-ui.select name="department_id" :label="__('recruitment.fields.department')" :options="$departments" :value="old('department_id', $opening->department_id)" placeholder="—" />
        <x-ui.select name="designation_id" :label="__('recruitment.fields.designation')" :options="$designations" :value="old('designation_id', $opening->designation_id)" placeholder="—" />
        <x-ui.select name="branch_id" :label="__('recruitment.fields.branch')" :options="$branches" :value="old('branch_id', $opening->branch_id)" placeholder="—" />
        <x-ui.input name="location" :label="__('recruitment.fields.location')" :value="old('location', $opening->location)" />
        <x-ui.select name="employment_type" :label="__('recruitment.fields.employment_type')" :options="__('employees.types')" :value="old('employment_type', $opening->employment_type ?? 'full_time')" required />
        <x-ui.input name="openings" type="number" min="1" :label="__('recruitment.fields.openings')" :value="old('openings', $opening->openings ?? 1)" required />
        <div class="sm:col-span-2"><x-ui.textarea name="description" :label="__('recruitment.fields.description')" :value="old('description', $opening->description)" rows="8" required /></div>
        <div class="sm:col-span-2"><x-ui.textarea name="requirements" :label="__('recruitment.fields.requirements')" :value="old('requirements', $opening->requirements)" rows="5" /></div>
        <x-ui.input name="currency" maxlength="3" :label="__('recruitment.fields.currency')" :value="old('currency', $cur)" />
        <x-ui.input name="closes_on" type="date" :label="__('recruitment.fields.closes_on')" :value="old('closes_on', $opening->closes_on?->toDateString())" />
        <x-ui.input name="salary_min" inputmode="decimal" :label="__('recruitment.fields.salary_min')" :value="old('salary_min', $opening->salary_min_minor !== null && $cur ? money_input($opening->salary_min_minor, $cur) : null)" />
        <x-ui.input name="salary_max" inputmode="decimal" :label="__('recruitment.fields.salary_max')" :value="old('salary_max', $opening->salary_max_minor !== null && $cur ? money_input($opening->salary_max_minor, $cur) : null)" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show_salary" value="1" @checked(old('show_salary', $opening->show_salary)) class="accent-[var(--brand-primary)]"> {{ __('recruitment.fields.show_salary') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $editing ? $opening->is_public : true)) class="accent-[var(--brand-primary)]"> {{ __('recruitment.fields.is_public') }}</label>
        <div class="flex gap-2 sm:col-span-2">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ $editing ? route('tenant.recruitment.openings.show', $opening) : route('tenant.recruitment.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
