@php
    $query = ['columns' => $result['keys'], 'status' => $config['status'], 'department_id' => $config['department_id'], 'branch_id' => $config['branch_id']];
@endphp
<x-layouts.tenant :title="$saved?->name ?? __('reports.builder')">
    <x-ui.page-header :title="$saved?->name ?? __('reports.builder')" :subtitle="__('reports.builder_help')">
        <x-slot:actions>
            <a href="{{ route('tenant.reports.index') }}" class="btn-secondary">{{ __('reports.title') }}</a>
            @can('reports.export')
                <a href="{{ route('tenant.reports.builder', array_merge($saved ? ['saved' => $saved->id] : $query, ['format' => 'csv'])) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('reports.export') }}</a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-4">
        <form method="GET" action="{{ route('tenant.reports.builder') }}" class="card h-fit space-y-4 p-5">
            <fieldset>
                <legend class="label">{{ __('reports.columns_label') }}</legend>
                <div class="max-h-72 space-y-1 overflow-y-auto">
                    @foreach ($columns as $k => $label)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="columns[]" value="{{ $k }}" @checked(in_array($k, $result['keys'], true)) class="accent-[var(--brand-primary)]"> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <x-ui.select name="status" :label="__('reports.filters')" :options="__('reports.status_filter')" :value="$config['status']" />
            <x-ui.select name="department_id" :label="__('reports.dimensions.department')" :options="$departments" :value="$config['department_id']" :placeholder="__('reports.all')" />
            <x-ui.select name="branch_id" :label="__('reports.dimensions.branch')" :options="$branches" :value="$config['branch_id']" :placeholder="__('reports.all')" />
            <button class="btn-primary w-full">{{ __('reports.apply') }}</button>
        </form>

        <div class="space-y-4 lg:col-span-3">
            @include('tenant.reports.partials.table', ['result' => $result])
            @if (count($result['rows']) >= 5000)<p class="text-xs text-ink-subtle">{{ __('reports.truncated') }}</p>@endif
            <form method="POST" action="{{ route('tenant.reports.builder.save') }}" class="card flex flex-wrap items-end gap-3 p-4" novalidate>@csrf
                @foreach ($result['keys'] as $c)<input type="hidden" name="columns[]" value="{{ $c }}">@endforeach
                <input type="hidden" name="status" value="{{ $config['status'] }}">
                @if ($config['department_id'])<input type="hidden" name="department_id" value="{{ $config['department_id'] }}">@endif
                @if ($config['branch_id'])<input type="hidden" name="branch_id" value="{{ $config['branch_id'] }}">@endif
                <div class="w-64"><x-ui.input name="name" :label="__('reports.save_as')" required /></div>
                @can('reports.manage')<label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="is_shared" value="1" class="accent-[var(--brand-primary)]"> {{ __('reports.share_with_all') }}</label>@endcan
                <button class="btn-secondary">{{ __('reports.save') }}</button>
            </form>
        </div>
    </div>
</x-layouts.tenant>
