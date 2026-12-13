<x-layouts.tenant :title="__('shifts.title')">
    <x-ui.page-header :title="__('shifts.title')" :subtitle="__('shifts.subtitle')">
        @can('shifts.manage')
            <x-slot:actions><a href="{{ route('tenant.shifts.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('shifts.new') }}</a></x-slot:actions>
        @endcan
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="grid gap-4 sm:grid-cols-2 lg:col-span-2">
            @forelse ($shifts as $s)
                <article class="card p-5 {{ $s->is_active ? '' : 'opacity-60' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div><h2 class="font-semibold">{{ $s->name }}</h2><p class="text-xs text-ink-subtle">{{ $s->code }}</p></div>
                        <div class="flex gap-1">
                            @if ($s->is_default)<span class="badge bg-brand/10 text-brand">{{ __('shifts.default') }}</span>@endif
                            @if ($s->crosses_midnight)<span class="badge bg-info/10 text-info">{{ __('shifts.night') }}</span>@endif
                        </div>
                    </div>
                    <p class="mt-3 text-2xl font-semibold tabular-nums">{{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }}</p>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('shifts.break_minutes') }}: {{ $s->break_minutes }} · {{ __('shifts.grace_minutes') }}: {{ $s->grace_minutes }}{{ $s->flexible ? ' · '.__('shifts.flexible') : '' }}</p>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('shifts.weekly_off') }}: {{ collect($s->weekly_off)->map(fn ($d) => __('shifts.days.'.$d))->implode(', ') ?: '—' }}</p>
                    <div class="mt-4 flex items-center justify-between">
                        <span class="text-xs text-ink-subtle">{{ __('shifts.assigned_count', ['count' => $s->active_assignments_count]) }}</span>
                        @can('shifts.manage')
                            <div class="flex gap-3">
                                <a href="{{ route('tenant.shifts.edit', $s->id) }}" class="text-sm font-medium text-brand hover:underline">{{ __('common.edit') }}</a>
                                <form method="POST" action="{{ route('tenant.shifts.destroy', $s->id) }}">@csrf @method('DELETE')<button class="text-sm text-danger hover:underline">{{ __('common.delete') }}</button></form>
                            </div>
                        @endcan
                    </div>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle sm:col-span-2">{{ __('shifts.empty') }}</p>
            @endforelse
        </div>

        @can('shifts.manage')
            @if ($shifts->where('is_active', true)->isNotEmpty())
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('shifts.assign') }}</h2>
                    <p class="mt-1 text-xs text-ink-subtle">{{ __('shifts.assign_help') }}</p>
                    <form method="POST" action="{{ route('tenant.shifts.assign') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.select name="shift_id" :label="__('shifts.shift')" :options="$shifts->where('is_active', true)->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all()" />
                        <div class="space-y-1.5">
                            <label for="f-employee_ids" class="label">{{ __('shifts.employees') }}</label>
                            <select id="f-employee_ids" name="employee_ids[]" multiple size="6" class="field">
                                @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->display_name }} ({{ $e->employee_code }})</option>@endforeach
                            </select>
                            @error('employee_ids')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.select name="department_id" :label="__('shifts.or_department')" :options="$departments->all()" :placeholder="'—'" />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input name="effective_from" type="date" :label="__('shifts.effective_from')" :value="now()->toDateString()" required />
                            <x-ui.input name="effective_to" type="date" :label="__('shifts.effective_to')" />
                        </div>
                        <button class="btn-primary w-full">{{ __('shifts.assign') }}</button>
                    </form>
                    @if ($recent->isNotEmpty())
                        <h3 class="mt-6 text-sm font-semibold">{{ __('shifts.recent') }}</h3>
                        <ul class="mt-2 space-y-1 text-xs text-ink-muted">
                            @foreach ($recent as $a)<li>{{ $a->employee?->display_name }} → {{ $a->shift?->name }} ({{ $a->effective_from->toDateString() }}{{ $a->effective_to ? ' – '.$a->effective_to->toDateString() : '' }})</li>@endforeach
                        </ul>
                    @endif
                </section>
            @endif
        @endcan
    </div>
</x-layouts.tenant>
