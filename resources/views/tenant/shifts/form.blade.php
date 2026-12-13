@php $editing = $shift->exists; $t = fn ($k) => __('shifts.'.$k); @endphp
<x-layouts.tenant :title="$editing ? __('shifts.edit') : __('shifts.new')">
    <x-ui.page-header :title="$editing ? __('shifts.edit').': '.$shift->name : __('shifts.new')" />
    <form method="POST" action="{{ $editing ? route('tenant.shifts.update', $shift->id) : route('tenant.shifts.store') }}" class="card grid max-w-3xl gap-4 p-6 sm:grid-cols-2" novalidate>
        @csrf @if ($editing) @method('PUT') @endif
        <x-ui.input name="name" :label="$t('name')" :value="$shift->name" required />
        <x-ui.input name="code" :label="$t('code')" :value="$shift->code" required />
        <x-ui.input name="start_time" type="time" :label="$t('start_time')" :value="substr((string) $shift->start_time, 0, 5)" required />
        <x-ui.input name="end_time" type="time" :label="$t('end_time')" :value="substr((string) $shift->end_time, 0, 5)" :hint="$t('night')" required />
        <x-ui.input name="break_minutes" type="number" min="0" :label="$t('break_minutes')" :value="$shift->break_minutes" />
        <x-ui.input name="grace_minutes" type="number" min="0" :label="$t('grace_minutes')" :value="$shift->grace_minutes" />
        <x-ui.input name="full_day_minutes" type="number" min="60" :label="$t('full_day_minutes')" :value="$shift->full_day_minutes" required />
        <x-ui.input name="half_day_minutes" type="number" min="30" :label="$t('half_day_minutes')" :value="$shift->half_day_minutes" required />
        <x-ui.input name="core_start" type="time" :label="$t('core_start')" :value="$shift->core_start ? substr($shift->core_start, 0, 5) : null" />
        <x-ui.input name="core_end" type="time" :label="$t('core_end')" :value="$shift->core_end ? substr($shift->core_end, 0, 5) : null" />
        <fieldset class="sm:col-span-2">
            <legend class="label">{{ $t('weekly_off') }}</legend>
            <div class="mt-2 flex flex-wrap gap-3">
                @foreach (range(1, 7) as $d)
                    <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="weekly_off[]" value="{{ $d }}" @checked(in_array($d, old('weekly_off', $shift->weekly_off ?? []))) class="accent-[var(--brand-primary)]"> {{ __('shifts.days.'.$d) }}</label>
                @endforeach
            </div>
        </fieldset>
        @foreach (['flexible', 'overtime_enabled', 'is_default', 'is_active'] as $flag)
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="{{ $flag }}" value="0"><input type="checkbox" name="{{ $flag }}" value="1" @checked(old($flag, $shift->{$flag})) class="accent-[var(--brand-primary)]"> {{ $t($flag) }}</label>
        @endforeach
        <div class="flex gap-3 sm:col-span-2">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ route('tenant.shifts.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
