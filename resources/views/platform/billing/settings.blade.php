<x-layouts.platform :title="__('billing.settings.title')">
    <x-ui.page-header :title="__('billing.settings.title')" :subtitle="__('billing.settings.subtitle')">
        <x-slot:actions>
            <a href="{{ route('platform.billing.events') }}" class="btn-secondary"><i data-lucide="scroll-text" class="size-4"></i>{{ __('billing.settings.events') }}</a>
        </x-slot:actions>
    </x-ui.page-header>
    @php $canManage = auth('platform')->user()->can('billing.manage'); @endphp

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('billing.settings.gateways') }}</h2>
        <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.settings.gateways_help') }} <code class="rounded bg-surface-sunken px-1">{{ url('webhooks/billing/{gateway}') }}</code></p>
        <ul class="mt-4 grid gap-3 sm:grid-cols-3">
            @foreach ($gateways as $key => $enabled)
                <li class="flex items-center justify-between rounded-lg border border-line px-4 py-3">
                    <span class="text-sm font-medium">{{ __('billing.gateway.names.'.$key) }}</span>
                    <span class="badge {{ $enabled ? 'bg-success/10 text-success' : 'bg-surface-sunken text-ink-muted' }}">{{ $enabled ? __('billing.settings.enabled') : __('billing.settings.disabled') }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('billing.coupon.title') }}</h2>
            @error('coupon')<p role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.coupon.code') }}</th>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.coupon.value') }}</th>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.coupon.redeemed') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($coupons as $c)
                            <tr class="{{ $c->is_active ? '' : 'opacity-60' }}">
                                <td class="px-3 py-2"><p class="font-mono font-medium">{{ $c->code }}</p><p class="text-xs text-ink-subtle">{{ $c->valid_until ? __('billing.coupon.valid_until').' '.$c->valid_until->toDateString() : '' }} {{ $c->plan_keys ? '· '.implode(', ', $c->plan_keys) : '' }}</p></td>
                                <td class="px-3 py-2">{{ $c->type === 'percent' ? rtrim(rtrim(bcdiv((string) $c->value, '100', 2), '0'), '.').'%' : money($c->value, $c->currency) }}</td>
                                <td class="px-3 py-2">{{ $c->redeemed_count }}{{ $c->max_redemptions ? ' / '.$c->max_redemptions : '' }}</td>
                                <td class="px-3 py-2 text-end">
                                    @if ($canManage)
                                        <div class="flex justify-end gap-3">
                                            <form method="POST" action="{{ route('platform.billing.coupons.toggle', $c) }}">@csrf<button class="text-xs text-brand hover:underline">{{ $c->is_active ? __('common.deactivate') : __('common.activate') }}</button></form>
                                            <form method="POST" action="{{ route('platform.billing.coupons.destroy', $c) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button></form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-ink-subtle">{{ __('billing.coupon.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canManage)
                <form method="POST" action="{{ route('platform.billing.coupons.store') }}" class="mt-6 grid gap-3 border-t border-line pt-4 sm:grid-cols-2" novalidate>
                    @csrf
                    <h3 class="text-sm font-semibold sm:col-span-2">{{ __('billing.coupon.add') }}</h3>
                    <x-ui.input name="code" :label="__('billing.coupon.code')" class="uppercase" required />
                    <x-ui.select name="type" :label="__('billing.coupon.type')" :options="['percent' => __('billing.coupon.percent'), 'fixed' => __('billing.coupon.fixed')]" />
                    <x-ui.input name="value" inputmode="decimal" :label="__('billing.coupon.value')" :hint="__('billing.coupon.value_help')" required />
                    <x-ui.input name="currency" maxlength="3" :label="__('billing.coupon.currency')" />
                    <x-ui.input name="max_redemptions" type="number" min="1" :label="__('billing.coupon.max_redemptions')" />
                    <x-ui.input name="description" :label="__('billing.coupon.description')" />
                    <x-ui.input name="valid_from" type="date" :label="__('billing.coupon.valid_from')" />
                    <x-ui.input name="valid_until" type="date" :label="__('billing.coupon.valid_until')" />
                    <fieldset class="sm:col-span-2">
                        <legend class="label">{{ __('billing.coupon.plans') }} <span class="text-xs font-normal text-ink-subtle">({{ __('billing.coupon.any_plan') }})</span></legend>
                        <div class="mt-2 flex flex-wrap gap-3">
                            @foreach ($plans as $p)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="plan_keys[]" value="{{ $p->key }}" class="accent-[var(--brand-primary)]"> {{ $p->name }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="sm:col-span-2"><button class="btn-primary">{{ __('billing.coupon.add') }}</button></div>
                </form>
            @endif
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('billing.tax.title') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.tax.help') }} {{ __('billing.tax.disclaimer') }}</p>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('common.name') }}</th>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.tax.rate') }}</th>
                        <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.tax.country') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($taxRates as $t)
                            <tr class="{{ $t->is_active ? '' : 'opacity-60' }}">
                                <td class="px-3 py-2">{{ $t->name }}
                                    @if ($t->is_default)<span class="badge bg-brand/10 text-brand">{{ __('billing.tax.default') }}</span>@endif
                                    @if ($t->is_inclusive)<span class="badge bg-surface-sunken text-ink-muted">{{ __('billing.tax.inclusive') }}</span>@endif</td>
                                <td class="px-3 py-2">{{ $t->percent() }}%</td>
                                <td class="px-3 py-2">{{ $t->country_code ?? '—' }}</td>
                                <td class="px-3 py-2 text-end">
                                    @if ($canManage)
                                        <div class="flex justify-end gap-3">
                                            <form method="POST" action="{{ route('platform.billing.tax.toggle', $t) }}">@csrf<button class="text-xs text-brand hover:underline">{{ $t->is_active ? __('common.deactivate') : __('common.activate') }}</button></form>
                                            <form method="POST" action="{{ route('platform.billing.tax.destroy', $t) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button></form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-ink-subtle">{{ __('billing.tax.empty') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canManage)
                <form method="POST" action="{{ route('platform.billing.tax.store') }}" class="mt-6 grid gap-3 border-t border-line pt-4 sm:grid-cols-3" novalidate>
                    @csrf
                    <h3 class="text-sm font-semibold sm:col-span-3">{{ __('billing.tax.add') }}</h3>
                    <x-ui.input name="name" :label="__('billing.tax.name')" required />
                    <x-ui.input name="rate" inputmode="decimal" :label="__('billing.tax.rate')" required />
                    <x-ui.input name="country_code" maxlength="2" :label="__('billing.tax.country')" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_inclusive" value="1" class="accent-[var(--brand-primary)]"> {{ __('billing.tax.inclusive') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default" value="1" class="accent-[var(--brand-primary)]"> {{ __('billing.tax.default') }}</label>
                    <div class="sm:col-span-3"><button class="btn-primary">{{ __('billing.tax.add') }}</button></div>
                </form>
            @endif
        </section>
    </div>
</x-layouts.platform>
