@php $typeLabel = __('lifecycle.types.'.$type); @endphp
<x-layouts.tenant :title="__('lifecycle.checklists_title', ['type' => $typeLabel])">
    <x-ui.page-header :title="__('lifecycle.checklists_title', ['type' => $typeLabel])">
        <x-slot:actions>
            @can($type.'.manage')
                <a href="{{ route('tenant.lifecycle.'.$type.'.templates') }}" class="btn-secondary">{{ __('lifecycle.templates') }}</a>
            @endcan
            @if ($type === 'offboarding')
                @can('offboarding.view')<a href="{{ route('tenant.lifecycle.resignations') }}" class="btn-secondary">{{ __('lifecycle.resignations_title') }}</a>@endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <nav class="flex gap-2">
        @foreach (['in_progress', 'completed'] as $s)
            <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ __('lifecycle.'.$s) }}</a>
        @endforeach
    </nav>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($checklists as $c)
                @php $pct = $c->tasks_count ? (int) round($c->done_count * 100 / $c->tasks_count) : 0; @endphp
                <a href="{{ route('tenant.lifecycle.checklist', $c->id) }}" class="card flex items-center gap-4 p-4 transition hover:border-brand">
                    @include('partials.employee-avatar', ['employee' => $c->employee])
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ $c->employee->display_name }}</p>
                        <p class="text-xs text-ink-subtle">{{ $c->name }} · {{ $c->reference_date->toDateString() }}</p>
                        <div class="mt-2 h-1.5 rounded-full bg-surface-sunken" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('lifecycle.progress', ['done' => $c->done_count, 'total' => $c->tasks_count]) }}">
                            <div class="h-1.5 rounded-full bg-brand" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                    <span class="text-sm tabular-nums text-ink-muted">{{ __('lifecycle.progress', ['done' => $c->done_count, 'total' => $c->tasks_count]) }}</span>
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('lifecycle.empty') }}</p>
            @endforelse
            {{ $checklists->links() }}
        </div>

        @can($type.'.manage')
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('lifecycle.start') }}</h2>
                <form method="POST" action="{{ route('tenant.lifecycle.'.$type.'.start') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.select name="employee_id" :label="__('lifecycle.employee')" :options="$employees" required />
                    <x-ui.select name="checklist_template_id" :label="__('lifecycle.template')" :options="$templates->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->items_count.')'.($t->is_default ? ' ★' : '')])->all()" :value="$templates->firstWhere('is_default', true)?->id" :placeholder="__('lifecycle.no_template')" />
                    <x-ui.input name="reference_date" type="date" :label="__('lifecycle.reference_date')" />
                    <button class="btn-primary w-full">{{ __('lifecycle.start') }}</button>
                </form>
            </section>
        @endcan
    </div>
</x-layouts.tenant>
