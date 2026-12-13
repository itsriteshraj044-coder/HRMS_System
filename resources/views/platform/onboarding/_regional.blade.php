{{-- Shared regional fields. $values: array of current values. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-ui.input name="country_code" :label="__('onboarding.regional.country')" :value="$values['country_code'] ?? ''" maxlength="2" />
    <x-ui.input name="timezone" :label="__('onboarding.regional.timezone')" :value="$values['timezone'] ?? 'UTC'" list="tz-list" required />
    <datalist id="tz-list">
        @foreach (\DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}">@endforeach
    </datalist>
    <div class="space-y-1.5">
        <label for="locale" class="block text-sm font-medium">{{ __('onboarding.regional.locale') }}</label>
        <select id="locale" name="locale" class="field">
            @foreach (\App\Http\Controllers\Platform\OnboardingController::LOCALES as $l)
                <option value="{{ $l }}" @selected(old('locale', $values['locale'] ?? 'en') === $l)>{{ __('onboarding.locales.'.$l) }} ({{ $l }})</option>
            @endforeach
        </select>
        <p class="text-xs text-ink-subtle">{{ __('onboarding.regional.locale_note') }}</p>
    </div>
    <x-ui.input name="currency" :label="__('onboarding.regional.currency')" :value="$values['currency'] ?? 'USD'" maxlength="3" required />
    <div class="space-y-1.5">
        <label for="date_format" class="block text-sm font-medium">{{ __('onboarding.regional.date_format') }}</label>
        <select id="date_format" name="date_format" class="field">
            @foreach (\App\Http\Controllers\Platform\OnboardingController::DATE_FORMATS as $f)
                <option value="{{ $f }}" @selected(old('date_format', $values['date_format'] ?? 'Y-m-d') === $f)>{{ now()->format($f) }} ({{ $f }})</option>
            @endforeach
        </select>
    </div>
    <div class="space-y-1.5">
        <label for="week_starts_on" class="block text-sm font-medium">{{ __('onboarding.regional.week_starts_on') }}</label>
        <select id="week_starts_on" name="week_starts_on" class="field">
            @foreach (__('onboarding.weekdays') as $i => $d)<option value="{{ $i }}" @selected((int) old('week_starts_on', $values['week_starts_on'] ?? 1) === $i)>{{ $d }}</option>@endforeach
        </select>
    </div>
    <div class="space-y-1.5">
        <label for="financial_year_start_month" class="block text-sm font-medium">{{ __('onboarding.regional.fy_start') }}</label>
        <select id="financial_year_start_month" name="financial_year_start_month" class="field">
            @foreach (__('onboarding.months') as $i => $m)<option value="{{ $i + 1 }}" @selected((int) old('financial_year_start_month', $values['financial_year_start_month'] ?? 1) === $i + 1)>{{ $m }}</option>@endforeach
        </select>
    </div>
</div>
