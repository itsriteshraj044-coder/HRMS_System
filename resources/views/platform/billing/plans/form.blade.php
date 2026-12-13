@php $editing = $plan->exists; $cur = old('currency', $plan->currency); @endphp
<x-layouts.platform :title="$editing ? __('billing.plans.edit') : __('billing.plans.new')">
    <x-ui.page-header :title="$editing ? __('billing.plans.edit').': '.$plan->name : __('billing.plans.new')" :subtitle="__('billing.plans.snapshot_note')" />

    <form method="POST" action="{{ $editing ? route('platform.plans.update', $plan) : route('platform.plans.store') }}" class="space-y-6" novalidate
          x-data="{ model: @js(old('billing_model', $plan->billing_model)) }">
        @csrf @if ($editing) @method('PUT') @endif

        <section class="card grid gap-4 p-6 md:grid-cols-2">
            <x-ui.input name="name" :label="__('billing.plans.name')" :value="$plan->name" required />
            @unless ($editing)
                <x-ui.input name="key" :label="__('billing.plans.key')" :hint="__('billing.plans.key_help')" />
            @endunless
            <x-ui.textarea name="description" :label="__('billing.plans.description')" :value="$plan->description" class="md:col-span-2" rows="2" />
            <div class="space-y-1.5">
                <label for="f-billing_model" class="label">{{ __('billing.plans.model') }}</label>
                <select id="f-billing_model" name="billing_model" class="field" x-model="model">
                    @foreach (\App\Models\Plan::MODELS as $m)<option value="{{ $m }}">{{ __('billing.models.'.$m) }}</option>@endforeach
                </select>
                @error('billing_model')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </div>
            <x-ui.select name="billing_interval" :label="__('billing.plans.interval')" :value="$plan->billing_interval"
                :options="collect(\App\Models\Plan::INTERVALS)->mapWithKeys(fn ($i) => [$i => ucfirst(__('billing.intervals.'.$i))])->all()" />
            <x-ui.input name="currency" :label="__('billing.plans.currency')" :value="$plan->currency" maxlength="3" class="uppercase" required />
            <x-ui.input name="price" inputmode="decimal" :label="__('billing.plans.price')" :value="money_input($plan->price_minor, $plan->currency)" />
            <template x-if="model === 'per_employee'">
                <div class="grid gap-4 md:col-span-2 md:grid-cols-2">
                    <x-ui.input name="per_employee_price" inputmode="decimal" :label="__('billing.plans.per_employee_price')" :value="money_input($plan->per_employee_minor, $plan->currency)" />
                    <x-ui.input name="included_employees" type="number" min="0" :label="__('billing.plans.included_employees')" :value="$plan->included_employees" />
                </div>
            </template>
            <x-ui.input name="setup_fee" inputmode="decimal" :label="__('billing.plans.setup_fee')" :value="money_input($plan->setup_fee_minor, $plan->currency)" />
            <x-ui.input name="trial_days" type="number" min="0" max="365" :label="__('billing.plans.trial_days')" :value="$plan->trial_days" />
            <x-ui.input name="grace_days" type="number" min="0" max="90" :label="__('billing.plans.grace_days')" :value="$plan->grace_days" />
            <x-ui.input name="sort_order" type="number" min="0" :label="__('billing.plans.sort_order')" :value="$plan->sort_order" />
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('billing.plans.limits') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.plans.limits_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (\App\Models\Plan::LIMITS as $limit)
                    <x-ui.input :name="$limit" type="number" min="1" :label="__('billing.limits.'.$limit)" :value="$plan->{$limit}" />
                @endforeach
            </div>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('billing.plans.features') }}</h2>
            <div class="mt-3 flex flex-wrap gap-4">
                @foreach (\App\Models\Plan::FEATURES as $f)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="features[]" value="{{ $f }}" @checked(in_array($f, old('features', array_keys(array_filter($plan->features ?? []))), true)) class="accent-[var(--brand-primary)]"> {{ __('billing.features.'.$f) }}</label>
                @endforeach
            </div>
            <div class="mt-4 flex flex-wrap gap-6 border-t border-line pt-4">
                <input type="hidden" name="is_active" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->is_active)) class="accent-[var(--brand-primary)]"> {{ __('billing.plans.active') }}</label>
                <input type="hidden" name="is_public" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $plan->is_public)) class="accent-[var(--brand-primary)]"> {{ __('billing.plans.public') }}</label>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('billing.plans.modules') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.plans.modules_help') }}</p>
            @error('module_prices')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
            <p class="mt-2 text-xs text-ink-subtle" x-show="model === 'module_based'">{{ __('billing.plans.module_prices_help') }}</p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($modules as $module)
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-line px-3 py-2">
                        <label class="flex min-w-0 items-center gap-2 text-sm">
                            <input type="checkbox" name="modules[]" value="{{ $module->key }}" @checked($module->is_core || in_array($module->key, old('modules', $plan->modules ?? []), true)) @disabled($module->is_core) class="accent-[var(--brand-primary)]">
                            <span class="truncate">{{ $module->name }}</span>
                        </label>
                        <label class="sr-only" for="mp-{{ $module->key }}">{{ __('billing.plans.module_prices') }} {{ $module->name }}</label>
                        <input id="mp-{{ $module->key }}" x-show="model === 'module_based'" name="module_prices[{{ $module->key }}]" inputmode="decimal" placeholder="0.00"
                               value="{{ old('module_prices.'.$module->key, isset($plan->module_prices[$module->key]) ? money_input($plan->module_prices[$module->key], $cur) : '') }}" class="field w-24 py-1 text-xs">
                    </div>
                @endforeach
            </div>
        </section>

        <div class="flex gap-3">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ route('platform.plans.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.platform>
