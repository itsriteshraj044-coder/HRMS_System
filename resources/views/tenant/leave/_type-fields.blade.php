@php $id = $type?->id ?? 'new'; $val = fn ($k, $d = null) => $type ? $type->{$k} : $d; @endphp
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="space-y-1.5"><label for="n-{{ $id }}" class="label">{{ $t('name') }}</label><input id="n-{{ $id }}" name="name" value="{{ $val('name') }}" class="field" required></div>
    @if (! $type)
        <div class="space-y-1.5"><label for="k-{{ $id }}" class="label">{{ $t('key') }}</label><input id="k-{{ $id }}" name="key" class="field" pattern="[a-z0-9_]+"></div>
    @endif
    <div class="space-y-1.5"><label for="c-{{ $id }}" class="label">{{ $t('color') }}</label><input id="c-{{ $id }}" type="color" name="color" value="{{ $val('color', '#4F46E5') }}" class="field h-10 p-1"></div>
    <div class="space-y-1.5"><label for="q-{{ $id }}" class="label">{{ $t('annual_quota') }}</label><input id="q-{{ $id }}" name="annual_quota" value="{{ $val('annual_quota') }}" inputmode="decimal" class="field" aria-describedby="qh-{{ $id }}"><p id="qh-{{ $id }}" class="text-xs text-ink-subtle">{{ $t('annual_quota_help') }}</p></div>
    <div class="space-y-1.5"><label for="a-{{ $id }}" class="label">{{ $t('accrual') }}</label>
        <select id="a-{{ $id }}" name="accrual" class="field">@foreach (['yearly', 'monthly'] as $a)<option value="{{ $a }}" @selected($val('accrual', 'yearly') === $a)>{{ __('leave.types.accruals.'.$a) }}</option>@endforeach</select></div>
    <div class="space-y-1.5"><label for="m-{{ $id }}" class="label">{{ $t('max_carry_forward') }}</label><input id="m-{{ $id }}" name="max_carry_forward" value="{{ $val('max_carry_forward') }}" inputmode="decimal" class="field"></div>
    <div class="space-y-1.5"><label for="mn-{{ $id }}" class="label">{{ $t('min_notice_days') }}</label><input id="mn-{{ $id }}" type="number" min="0" name="min_notice_days" value="{{ $val('min_notice_days', 0) }}" class="field"></div>
    <div class="space-y-1.5"><label for="mc-{{ $id }}" class="label">{{ $t('max_consecutive_days') }}</label><input id="mc-{{ $id }}" type="number" min="1" name="max_consecutive_days" value="{{ $val('max_consecutive_days') }}" class="field"></div>
    <div class="space-y-1.5"><label for="g-{{ $id }}" class="label">{{ $t('gender') }}</label>
        <select id="g-{{ $id }}" name="gender" class="field"><option value="">{{ $t('any') }}</option>@foreach (['female', 'male'] as $g)<option value="{{ $g }}" @selected($val('gender') === $g)>{{ __('employees.genders.'.$g) }}</option>@endforeach</select></div>
</div>
<div class="mt-4 flex flex-wrap gap-5">
    @foreach (['is_paid' => true, 'prorate_joiners' => true, 'carry_forward' => false, 'allow_half_day' => true, 'allow_negative' => false, 'is_active' => true] as $flag => $default)
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $flag }}" value="1" @checked($val($flag, $default)) class="accent-[var(--brand-primary)]"> {{ $t($flag) }}</label>
    @endforeach
</div>
