@php $title = __('reports.catalogue.'.$key)[0]; @endphp
<x-layouts.tenant :title="$title">
    <x-ui.page-header :title="$title" :subtitle="__('reports.catalogue.'.$key)[1]">
        <x-slot:actions>
            <a href="{{ route('tenant.reports.index') }}" class="btn-secondary">{{ __('reports.title') }}</a>
            @can('reports.export')
                <a href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('reports.export') }}</a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>
    @if (in_array($key, ['headcount', 'learning'], true))
        @if ($key === 'headcount')
            <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
                <div class="w-56"><x-ui.select name="by" :label="__('reports.group_by')" :options="collect($dimensions)->mapWithKeys(fn ($d) => [$d => __('reports.dimensions.'.$d)])->all()" :value="$filters['by']" /></div>
                <button class="btn-secondary">{{ __('reports.apply') }}</button>
            </form>
        @endif
    @else
        <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
            <div><label for="from" class="label">{{ __('reports.from') }}</label><input id="from" type="date" name="from" value="{{ $filters['from']->toDateString() }}" class="field"></div>
            <div><label for="to" class="label">{{ __('reports.to') }}</label><input id="to" type="date" name="to" value="{{ $filters['to']->toDateString() }}" class="field"></div>
            <button class="btn-secondary">{{ __('reports.apply') }}</button>
        </form>
    @endif
    @include('tenant.reports.partials.table', ['result' => $result])
</x-layouts.tenant>
