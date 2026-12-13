<x-layouts.tenant :title="__('billing.title')">
    <x-ui.page-header :title="__('billing.title')" :subtitle="__('billing.subtitle')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">
            <h2 class="font-semibold">{{ __('billing.subscription.title') }}</h2>
            @if ($subscription)
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <p class="text-xl font-semibold">{{ $subscription->plan->name }}</p>
                    <span class="badge {{ $subscription->isInGoodStanding() ? ($subscription->status === 'past_due' ? 'bg-warning/10 text-warning' : 'bg-success/10 text-success') : 'bg-danger/10 text-danger' }}">{{ __('billing.subscription.statuses.'.$subscription->status) }}</span>
                </div>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-subtle">{{ __('billing.subscription.period_amount') }}</dt><dd class="font-medium">{{ money($periodAmount, $subscription->currency) }} / {{ __('billing.intervals.'.$subscription->billing_interval) }}</dd></div>
                    <div><dt class="text-ink-subtle">{{ $subscription->status === 'trialing' ? __('billing.subscription.trial_ends') : __('billing.subscription.period') }}</dt>
                        <dd class="font-medium">{{ $subscription->status === 'trialing' ? $subscription->trial_ends_at?->toDateString() : ($subscription->current_period_start?->toDateString().' → '.($subscription->current_period_end?->toDateString() ?? '∞')) }}</dd></div>
                    <div><dt class="text-ink-subtle">{{ __('billing.subscription.auto_renew') }}</dt><dd class="font-medium">{{ $subscription->auto_renew && ! $subscription->cancel_at_period_end ? __('common.yes') : __('common.no') }}</dd></div>
                </dl>
                @if ($subscription->status === 'past_due' && $subscription->grace_ends_at)
                    <p class="mt-4 rounded-lg bg-warning/5 px-3 py-2 text-sm text-warning">{{ __('billing.expired.past_due', ['date' => $subscription->grace_ends_at->toDateString()]) }}</p>
                @endif
                @if ($subscription->scheduled_plan_id)
                    <p class="mt-4 rounded-lg bg-info/5 px-3 py-2 text-sm text-info">{{ __('billing.subscription.scheduled', ['plan' => $subscription->scheduledPlan?->name, 'date' => $subscription->current_period_end?->toDateString()]) }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-1">
                    @foreach (\App\Models\Plan::FEATURES as $f)
                        <span class="badge {{ $subscription->plan->hasFeature($f) ? 'bg-brand/10 text-brand' : 'bg-surface-sunken text-ink-subtle line-through' }}">{{ __('billing.features.'.$f) }}</span>
                    @endforeach
                </div>
            @else
                <p class="mt-3 text-sm text-ink-muted">{{ __('billing.subscription.none') }}</p>
            @endif
        </section>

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
    </div>

    <section class="card overflow-hidden">
        <h2 class="px-6 pt-5 font-semibold">{{ __('billing.invoice.title') }}</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.invoice.number') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium sm:table-cell">{{ __('billing.invoice.issued') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium sm:table-cell">{{ __('billing.invoice.due') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('billing.invoice.total') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.invoice.status') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($invoices as $inv)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('tenant.billing.invoices.show', $inv) }}" class="font-medium text-brand hover:underline">{{ $inv->number }}</a></td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ $inv->issue_date?->toDateString() }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ $inv->due_date?->toDateString() }}</td>
                            <td class="px-4 py-3 text-end font-medium">{{ money($inv->total_minor, $inv->currency) }}</td>
                            <td class="px-4 py-3">@include('partials.invoice-status', ['invoice' => $inv])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('billing.invoice.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    {{ $invoices->links() }}
</x-layouts.tenant>
