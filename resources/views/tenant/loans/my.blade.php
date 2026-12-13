<x-layouts.tenant :title="__('loans.my_title')">
    <x-ui.page-header :title="__('loans.my_title')" :subtitle="__('loans.help')" />
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($loans as $l)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ __('loans.kinds.'.$l->kind) }} · {{ money($l->principal_minor, $l->currency) }}</p>
                        @include('partials.claim-status', ['status' => $l->status, 'label' => __('loans.statuses.'.$l->status)])
                    </div>
                    @if ($l->status !== 'requested')
                        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <div><dt class="text-ink-subtle">{{ __('loans.emi') }}</dt><dd>{{ money($l->emi_minor, $l->currency) }}</dd></div>
                            <div><dt class="text-ink-subtle">{{ __('loans.total_payable') }}</dt><dd>{{ money($l->total_payable_minor, $l->currency) }}</dd></div>
                            <div><dt class="text-ink-subtle">{{ __('loans.outstanding') }}</dt><dd class="font-semibold">{{ money($l->outstanding_minor, $l->currency) }}</dd></div>
                            <div><dt class="text-ink-subtle">{{ __('loans.start_period') }}</dt><dd>{{ $l->start_period ?? '—' }}</dd></div>
                        </dl>
                    @endif
                    @if ($l->decision_note)<p class="mt-2 text-xs text-ink-subtle">{{ $l->decision_note }}</p>@endif
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('loans.empty') }}</p>
            @endforelse
        </div>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('loans.request') }}</h2>
            <form method="POST" action="{{ route('tenant.loans.request') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.select name="kind" :label="__('loans.kind')" :options="['loan' => __('loans.kinds.loan'), 'advance' => __('loans.kinds.advance')]" />
                <x-ui.input name="amount" inputmode="decimal" :label="__('loans.amount').' ('.$currency.')'" required />
                <x-ui.input name="installments" type="number" min="1" max="120" :label="__('loans.installments')" value="6" required />
                <x-ui.textarea name="reason" :label="__('loans.reason')" rows="2" required />
                <button class="btn-primary w-full">{{ __('loans.submit') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
