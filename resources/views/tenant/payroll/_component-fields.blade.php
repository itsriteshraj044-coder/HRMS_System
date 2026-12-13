<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
    <div class="space-y-1.5 lg:col-span-2"><label for="cn-{{ $id }}" class="label">{{ $t('name') }}</label><input id="cn-{{ $id }}" name="name" value="{{ $v('name') }}" class="field" required></div>
    <div class="space-y-1.5"><label for="cc-{{ $id }}" class="label">{{ $t('code') }}</label><input id="cc-{{ $id }}" name="code" value="{{ $v('code') }}" class="field uppercase" required></div>
    <div class="space-y-1.5"><label for="ct-{{ $id }}" class="label">{{ $t('type') }}</label>
        <select id="ct-{{ $id }}" name="type" class="field">@foreach (\App\Models\SalaryComponent::TYPES as $ty)<option value="{{ $ty }}" @selected($v('type', 'earning') === $ty)>{{ __('payroll.types.'.$ty) }}</option>@endforeach</select></div>
    <div class="space-y-1.5"><label for="ca-{{ $id }}" class="label">{{ $t('calculation') }}</label>
        <select id="ca-{{ $id }}" name="calculation" class="field">@foreach (\App\Models\SalaryComponent::CALCULATIONS as $ca)<option value="{{ $ca }}" @selected($v('calculation', 'fixed') === $ca)>{{ __('payroll.calculations.'.$ca) }}</option>@endforeach</select></div>
    <div class="space-y-1.5"><label for="cp-{{ $id }}" class="label">{{ $t('percent') }}</label><input id="cp-{{ $id }}" name="percent" value="{{ $pct }}" inputmode="decimal" class="field"></div>
    <div class="space-y-1.5"><label for="co-{{ $id }}" class="label">{{ $t('sort_order') }}</label><input id="co-{{ $id }}" type="number" min="0" name="sort_order" value="{{ $v('sort_order', 0) }}" class="field"></div>
    <div class="space-y-1.5 lg:col-span-2"><label for="cg-{{ $id }}" class="label">{{ __('payroll.journal.gl_account') }}</label><input id="cg-{{ $id }}" name="gl_account" value="{{ $v('gl_account') }}" maxlength="40" class="field"></div>
</div>
<div class="mt-3 flex flex-wrap gap-5">
    @foreach (['is_basic' => false, 'taxable' => true, 'prorate' => true, 'is_active' => true] as $flag => $default)
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $flag }}" value="1" @checked($v($flag, $default)) class="accent-[var(--brand-primary)]"> {{ $t($flag) }}</label>
    @endforeach
</div>
@error('is_basic')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
