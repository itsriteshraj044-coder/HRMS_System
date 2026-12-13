<x-layouts.platform :title="__('billing.plans.title')">
    <x-ui.page-header :title="__('billing.plans.title')" :subtitle="__('billing.plans.subtitle')">
        @can('plans.manage')
            <x-slot:actions>
                <a href="{{ route('platform.plans.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('billing.plans.new') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>
    @error('plan') <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div> @enderror
    <p class="text-xs text-ink-subtle">{{ __('billing.plans.snapshot_note') }}</p>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($plans as $plan)
            <article class="card flex flex-col p-5 {{ $plan->is_active ? '' : 'opacity-70' }}">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-semibold">{{ $plan->name }}</h2>
                        <p class="text-xs text-ink-subtle">{{ $plan->key }} · {{ __('billing.models.'.$plan->billing_model) }}</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-1">
                        @unless ($plan->is_active)<span class="badge bg-warning/10 text-warning">{{ __('common.inactive') }}</span>@endunless
                        @unless ($plan->is_public)<span class="badge bg-surface-sunken text-ink-muted">{{ __('common.private') }}</span>@endunless
                    </div>
                </div>
                <p class="mt-4 text-2xl font-semibold">{{ money($plan->price_minor, $plan->currency) }}
                    <span class="text-sm font-normal text-ink-subtle">/ {{ __('billing.intervals.'.$plan->billing_interval) }}</span></p>
                @if ($plan->billing_model === 'per_employee')
                    <p class="text-sm text-ink-muted">+ {{ money($plan->per_employee_minor, $plan->currency) }} {{ __('billing.plans.per_employee_price') }} ({{ $plan->included_employees }} {{ __('billing.plans.included_employees') }})</p>
                @endif
                @if ($plan->setup_fee_minor > 0)
                    <p class="text-sm text-ink-muted">{{ __('billing.plans.setup_fee') }}: {{ money($plan->setup_fee_minor, $plan->currency) }}</p>
                @endif
                <dl class="mt-4 grid grid-cols-2 gap-2 text-xs">
                    @foreach (\App\Models\Plan::LIMITS as $limit)
                        <div><dt class="text-ink-subtle">{{ __('billing.limits.'.$limit) }}</dt><dd class="font-medium">{{ $plan->{$limit} ?? __('billing.limits.unlimited') }}</dd></div>
                    @endforeach
                </dl>
                <div class="mt-4 flex flex-wrap gap-1">
                    @foreach (\App\Models\Plan::FEATURES as $f)
                        @if ($plan->hasFeature($f))<span class="badge bg-brand/10 text-brand">{{ __('billing.features.'.$f) }}</span>@endif
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-ink-subtle">{{ count($plan->modules ?? []) }} {{ __('billing.plans.modules') }} · {{ __('billing.plans.subscribers') }}: {{ $plan->active_subscriptions_count }}</p>
                @can('plans.manage')
                    <div class="mt-auto flex items-center gap-3 pt-4">
                        <a href="{{ route('platform.plans.edit', $plan) }}" class="btn-secondary px-3 py-1.5 text-xs">{{ __('common.edit') }}</a>
                        @if ($plan->active_subscriptions_count === 0)
                            <form method="POST" action="{{ route('platform.plans.destroy', $plan) }}">@csrf @method('DELETE')
                                <button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button>
                            </form>
                        @endif
                    </div>
                @endcan
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle md:col-span-2 xl:col-span-3">{{ __('billing.plans.empty') }}</p>
        @endforelse
    </div>
</x-layouts.platform>
