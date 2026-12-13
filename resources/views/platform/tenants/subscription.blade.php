<x-layouts.platform :title="$tenant->name.' — '.__('billing.subscription.title')">
    @include('platform.tenants._tabs')
    @php $canManage = auth('platform')->user()->can('subscriptions.manage'); $canBill = auth('platform')->user()->can('billing.manage'); @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('billing.subscription.title') }}</h2>
                @if ($current)
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <p class="text-xl font-semibold">{{ $current->plan->name }}</p>
                        <span class="badge {{ $current->isInGoodStanding() ? ($current->status === 'past_due' ? 'bg-warning/10 text-warning' : 'bg-success/10 text-success') : 'bg-danger/10 text-danger' }}">{{ __('billing.subscription.statuses.'.$current->status) }}</span>
                    </div>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                        <div><dt class="text-ink-subtle">{{ __('billing.subscription.period_amount') }}</dt><dd class="font-medium">{{ money($periodAmount, $current->currency) }} / {{ __('billing.intervals.'.$current->billing_interval) }}</dd></div>
                        <div><dt class="text-ink-subtle">{{ __('billing.subscription.period') }}</dt><dd class="font-medium">{{ $current->current_period_start?->toDateString() }} → {{ $current->current_period_end?->toDateString() ?? '∞' }}</dd></div>
                        @if ($current->trial_ends_at && $current->status === 'trialing')
                            <div><dt class="text-ink-subtle">{{ __('billing.subscription.trial_ends') }}</dt><dd class="font-medium">{{ $current->trial_ends_at->toDateString() }}</dd></div>
                        @endif
                        @if ($current->grace_ends_at)
                            <div><dt class="text-ink-subtle">{{ __('billing.subscription.grace_ends') }}</dt><dd class="font-medium text-warning">{{ $current->grace_ends_at->toDateString() }}</dd></div>
                        @endif
                        <div><dt class="text-ink-subtle">{{ __('billing.subscription.auto_renew') }}</dt><dd class="font-medium">{{ $current->auto_renew ? __('common.yes') : __('common.no') }}</dd></div>
                        @if ($current->plan->billing_model === 'per_employee')
                            <div><dt class="text-ink-subtle">{{ __('billing.subscription.quantity') }}</dt><dd class="font-medium">{{ $current->quantity }}</dd></div>
                        @endif
                        @if ($current->module_keys)
                            <div class="sm:col-span-3"><dt class="text-ink-subtle">{{ __('billing.subscription.modules') }}</dt><dd class="font-medium">{{ implode(', ', $current->module_keys) }}</dd></div>
                        @endif
                    </dl>
                    @if ($current->scheduled_plan_id)
                        <p class="mt-4 rounded-lg bg-info/5 px-3 py-2 text-sm text-info">{{ __('billing.subscription.scheduled', ['plan' => $current->scheduledPlan?->name, 'date' => $current->current_period_end?->toDateString()]) }}</p>
                    @endif
                    @if ($current->cancel_at_period_end)
                        <p class="mt-4 rounded-lg bg-warning/5 px-3 py-2 text-sm text-warning">{{ __('billing.subscription.cancel_pending', ['date' => $current->current_period_end?->toDateString()]) }}</p>
                    @endif

                    @if ($canManage && ! in_array($current->status, ['cancelled', 'expired'], true))
                        <div class="mt-5 flex flex-wrap gap-2 border-t border-line pt-4">
                            @if ($current->cancel_at_period_end)
                                <form method="POST" action="{{ route('platform.tenants.subscription.resume', $tenant) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('billing.subscription.resume') }}</button></form>
                            @endif
                            <form method="POST" action="{{ route('platform.tenants.subscription.auto-renew', $tenant) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('billing.subscription.toggle_renew', ['state' => __('billing.subscription.renew_states.'.($current->auto_renew ? 'off' : 'on'))]) }}</button></form>
                            @if ($current->status === 'trialing')
                                <form method="POST" action="{{ route('platform.tenants.subscription.extend', $tenant) }}" class="flex items-center gap-2">@csrf
                                    <label for="days" class="sr-only">{{ __('billing.subscription.extend_days') }}</label>
                                    <input id="days" name="days" type="number" min="1" max="90" value="7" class="field w-20 py-1.5 text-xs">
                                    <button class="btn-secondary px-3 py-1.5 text-xs">{{ __('billing.subscription.extend') }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                @else
                    <p class="mt-3 text-sm text-ink-muted">{{ __('billing.subscription.none') }}</p>
                    <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.subscription.none_help') }}</p>
                @endif
            </section>

            @if ($canManage && $plans->isNotEmpty())
                @php $planData = $plans->mapWithKeys(fn ($p) => [$p->id => ['model' => $p->billing_model, 'trial' => $p->trial_days, 'modules' => array_keys($p->module_prices ?? [])]]); @endphp
                @if ($current && ! in_array($current->status, ['cancelled', 'expired'], true))
                    <section class="card p-6" x-data="{ plan: '{{ old('plan_id', $current->plan_id) }}', plans: @js($planData) }">
                        <h2 class="font-semibold">{{ __('billing.subscription.change') }}</h2>
                        <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.subscription.change_help') }}</p>
                        <form method="POST" action="{{ route('platform.tenants.subscription.change', $tenant) }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
                            @csrf @method('PUT')
                            <div class="space-y-1.5">
                                <label for="c-plan" class="label">{{ __('billing.subscription.plan') }}</label>
                                <select id="c-plan" name="plan_id" class="field" x-model="plan">
                                    @foreach ($plans as $p)<option value="{{ $p->id }}" @disabled($p->currency !== $current->currency)>{{ $p->name }} — {{ money($p->price_minor, $p->currency) }} / {{ __('billing.intervals.'.$p->billing_interval) }}</option>@endforeach
                                </select>
                            </div>
                            <template x-if="plans[plan]?.model === 'per_employee'">
                                <x-ui.input name="quantity" type="number" min="0" :label="__('billing.subscription.quantity')" :value="$current->quantity" />
                            </template>
                            <template x-if="plans[plan]?.model === 'module_based'">
                                <fieldset class="sm:col-span-2"><legend class="label">{{ __('billing.subscription.modules') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-3">
                                        <template x-for="m in plans[plan].modules" :key="m">
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="module_keys[]" :value="m" :checked="@js($current->module_keys ?? []).includes(m)" class="accent-[var(--brand-primary)]"> <span x-text="m"></span></label>
                                        </template>
                                    </div>
                                </fieldset>
                            </template>
                            <div class="sm:col-span-2"><button class="btn-primary">{{ __('billing.subscription.change') }}</button></div>
                        </form>
                    </section>
                @endif

                <section class="card p-6" x-data="{ plan: '{{ old('plan_id', $plans->first()->id) }}', trial: {{ old('trial') ? 'true' : 'false' }}, plans: @js($planData) }">
                    <h2 class="font-semibold">{{ __('billing.subscription.start') }}</h2>
                    @if ($current)<p class="mt-1 text-xs text-warning">{{ __('billing.subscription.replace_warning') }}</p>@endif
                    <form method="POST" action="{{ route('platform.tenants.subscription.store', $tenant) }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
                        @csrf
                        <div class="space-y-1.5">
                            <label for="s-plan" class="label">{{ __('billing.subscription.plan') }}</label>
                            <select id="s-plan" name="plan_id" class="field" x-model="plan">
                                @foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }} — {{ money($p->price_minor, $p->currency) }} / {{ __('billing.intervals.'.$p->billing_interval) }}</option>@endforeach
                            </select>
                            @error('plan_id')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input name="coupon" :label="__('billing.subscription.coupon')" />
                        <template x-if="plans[plan]?.model === 'per_employee'">
                            <x-ui.input name="quantity" type="number" min="0" :label="__('billing.subscription.quantity')" :hint="__('billing.subscription.quantity_help')" />
                        </template>
                        <template x-if="plans[plan]?.model === 'module_based'">
                            <fieldset class="sm:col-span-2"><legend class="label">{{ __('billing.subscription.modules') }}</legend>
                                <div class="mt-2 flex flex-wrap gap-3">
                                    <template x-for="m in plans[plan].modules" :key="m">
                                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="module_keys[]" :value="m" class="accent-[var(--brand-primary)]"> <span x-text="m"></span></label>
                                    </template>
                                </div>
                            </fieldset>
                        </template>
                        <div class="space-y-2">
                            <input type="hidden" name="trial" value="0">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="trial" value="1" x-model="trial" class="accent-[var(--brand-primary)]"> {{ __('billing.subscription.trial') }}</label>
                            <div x-show="trial"><input name="trial_days" type="number" min="1" max="365" :value="plans[plan]?.trial || 14" class="field" aria-label="{{ __('billing.subscription.trial_days') }}"></div>
                        </div>
                        <x-ui.textarea name="notes" :label="__('billing.subscription.notes')" rows="2" />
                        <div class="sm:col-span-2"><button class="btn-primary">{{ __('billing.subscription.start') }}</button></div>
                    </form>
                </section>
            @endif

            @if ($canManage && $current && ! in_array($current->status, ['cancelled', 'expired'], true))
                <section class="card border-danger/30 p-6">
                    <h2 class="font-semibold text-danger">{{ __('billing.subscription.cancel') }}</h2>
                    <form method="POST" action="{{ route('platform.tenants.subscription.cancel', $tenant) }}" class="mt-4 space-y-3" novalidate>
                        @csrf
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="when" value="period_end" checked class="accent-[var(--brand-primary)]"> {{ __('billing.subscription.cancel_period_end') }}</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="when" value="now" class="accent-[var(--brand-primary)]"> {{ __('billing.subscription.cancel_now') }}</label>
                        <x-ui.input name="confirm" :label="__('billing.subscription.cancel_confirm', ['slug' => $tenant->slug])" autocomplete="off" />
                        <button class="btn-danger">{{ __('billing.subscription.cancel') }}</button>
                    </form>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('billing.subscription.usage') }}</h2>
                <ul class="mt-4 space-y-3 text-sm">
                    @foreach ($usage as $key => $u)
                        <li>
                            <div class="flex justify-between"><span>{{ __('billing.limits.'.$key) }}</span><span class="font-medium">{{ $u['used'] }} / {{ $u['limit'] ?? __('billing.limits.unlimited') }}</span></div>
                            @if ($u['limit'])
                                @php $pct = min(100, (int) round($u['used'] / max(1, $u['limit']) * 100)); @endphp
                                <div class="mt-1 h-1.5 rounded-full bg-surface-sunken" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('billing.limits.'.$key) }}"><div class="h-1.5 rounded-full {{ $pct >= 90 ? 'bg-danger' : 'bg-brand' }}" style="width: {{ $pct }}%"></div></div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card p-6">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">{{ __('billing.invoice.title') }}</h2>
                    @if ($canBill)<a href="{{ route('platform.tenants.invoices.create', $tenant) }}" class="text-sm font-medium text-brand hover:underline">{{ __('billing.invoice.new') }}</a>@endif
                </div>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($invoices as $inv)
                        <li class="flex items-center justify-between gap-2 py-2">
                            <a href="{{ route('platform.invoices.show', $inv) }}" class="text-brand hover:underline">{{ $inv->displayNumber() }}</a>
                            <span class="flex items-center gap-2">{{ money($inv->total_minor, $inv->currency) }} @include('partials.invoice-status', ['invoice' => $inv])</span>
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ __('billing.invoice.empty') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('billing.subscription.history') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @forelse ($history as $h)
                        <li class="flex justify-between gap-2"><span>{{ $h->plan->name }} <span class="text-xs text-ink-subtle">{{ $h->created_at->toDateString() }}</span></span><span class="text-xs">{{ __('billing.subscription.statuses.'.$h->status) }}</span></li>
                    @empty
                        <li class="text-ink-subtle">—</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-layouts.platform>
