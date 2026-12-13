@php $editing = $project->exists; @endphp
<x-layouts.tenant :title="$editing ? __('projects.edit') : __('projects.new')">
    <x-ui.page-header :title="$editing ? __('projects.edit') : __('projects.new')" />
    <form method="POST" action="{{ $editing ? route('tenant.projects.update', $project) : route('tenant.projects.store') }}" class="card grid gap-4 p-6 sm:grid-cols-2" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-ui.input name="name" :label="__('projects.name')" :value="old('name', $project->name)" required />
        <x-ui.input name="code" maxlength="30" :label="__('projects.code')" :value="old('code', $project->code)" required />
        <x-ui.input name="client" :label="__('projects.client')" :value="old('client', $project->client)" />
        <x-ui.select name="manager_employee_id" :label="__('projects.manager')" :options="$employees" :value="old('manager_employee_id', $project->manager_employee_id)" placeholder="—" />
        <x-ui.input name="starts_on" type="date" :label="__('projects.starts_on')" :value="old('starts_on', $project->starts_on?->toDateString())" />
        <x-ui.input name="ends_on" type="date" :label="__('projects.ends_on')" :value="old('ends_on', $project->ends_on?->toDateString())" />
        <x-ui.input name="budget_hours" type="number" min="1" :label="__('projects.budget_hours')" :value="old('budget_hours', $project->budget_hours)" />
        <x-ui.select name="status" :label="__('projects.status')" :options="__('projects.statuses')" :value="old('status', $project->status ?? 'active')" />
        <div class="sm:col-span-2"><x-ui.textarea name="description" :label="__('projects.description')" :value="old('description', $project->description)" rows="4" /></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_billable" value="1" @checked(old('is_billable', $project->is_billable)) class="accent-[var(--brand-primary)]"> {{ __('projects.is_billable') }}</label>
        <div class="flex gap-2 sm:col-span-2">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ $editing ? route('tenant.projects.show', $project) : route('tenant.projects.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
