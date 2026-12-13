<x-layouts.tenant :title="__('holidays.title')">
    <x-ui.page-header :title="__('holidays.title')" :subtitle="__('holidays.subtitle')" />
    @php $canManage = auth()->user()->can('holidays.manage'); @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($calendar)
                <section class="card p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <form method="GET" class="flex gap-2">
                            <label for="calendar" class="sr-only">{{ __('holidays.calendar') }}</label>
                            <select id="calendar" name="calendar" class="field">
                                @foreach ($calendars as $c)<option value="{{ $c->id }}" @selected($c->id === $calendar->id)>{{ $c->name }}{{ $c->is_default ? ' ('.__('holidays.default').')' : '' }}{{ $c->branch ? ' — '.$c->branch->name : '' }}</option>@endforeach
                            </select>
                            <label for="year" class="sr-only">{{ __('holidays.year') }}</label>
                            <input id="year" name="year" type="number" min="2000" max="2100" value="{{ $year }}" class="field w-24">
                            <button class="btn-secondary">{{ __('common.filter') }}</button>
                        </form>
                        @if ($canManage)
                            <form method="POST" action="{{ route('tenant.holidays.calendars.destroy', $calendar->id) }}">@csrf @method('DELETE')<button class="text-sm text-danger hover:underline">{{ __('holidays.delete_calendar') }}</button></form>
                        @endif
                    </div>
                    <ul class="mt-5 divide-y divide-line">
                        @forelse ($holidays as $h)
                            <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                                <span><span class="inline-block w-28 tabular-nums text-ink-muted">{{ $h->date->format('D d M') }}</span> {{ $h->name }}
                                    @if ($h->is_optional)<span class="badge bg-surface-sunken text-ink-muted">{{ __('holidays.optional_badge') }}</span>@endif</span>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('tenant.holidays.destroy', [$calendar->id, $h->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button></form>
                                @endif
                            </li>
                        @empty
                            <li class="py-6 text-center text-sm text-ink-subtle">{{ __('holidays.empty', ['year' => $year]) }}</li>
                        @endforelse
                    </ul>
                    @if ($canManage)
                        <form method="POST" action="{{ route('tenant.holidays.store', $calendar->id) }}" class="mt-5 grid gap-3 border-t border-line pt-4 sm:grid-cols-4" novalidate>@csrf
                            <x-ui.input name="date" type="date" :label="__('holidays.date')" required />
                            <x-ui.input name="name" :label="__('holidays.holiday')" class="sm:col-span-2" required />
                            <label class="flex items-center gap-2 pt-6 text-sm"><input type="checkbox" name="is_optional" value="1" class="accent-[var(--brand-primary)]"> {{ __('holidays.optional') }}</label>
                            <div class="sm:col-span-4"><button class="btn-primary">{{ __('holidays.add') }}</button></div>
                        </form>
                    @endif
                </section>
            @else
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('holidays.no_calendars') }}</p>
            @endif
        </div>

        @if ($canManage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('holidays.new_calendar') }}</h2>
                <form method="POST" action="{{ route('tenant.holidays.calendars.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="name" :label="__('holidays.name')" required />
                    <x-ui.input name="country_code" maxlength="2" :label="__('holidays.country')" />
                    <x-ui.select name="branch_id" :label="__('holidays.branch')" :hint="__('holidays.branch_help')" :options="$branches->all()" :placeholder="'—'" />
                    @if ($calendars->isNotEmpty())
                        <x-ui.select name="copy_from" :label="__('holidays.copy_from')" :options="$calendars->pluck('name', 'id')->all()" :placeholder="'—'" />
                    @endif
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default" value="1" class="accent-[var(--brand-primary)]"> {{ __('holidays.is_default') }}</label>
                    <button class="btn-primary w-full">{{ __('common.create') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
