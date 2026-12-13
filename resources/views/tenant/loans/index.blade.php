<x-layouts.tenant :title="__('loans.index_title')">
    <x-ui.page-header :title="__('loans.index_title')" :subtitle="__('loans.help')" />
    <nav class="flex gap-2" aria-label="{{ __('loans.status') }}">
        @foreach (['requested', 'approved', 'closed', 'rejected'] as $s)
            <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ __('loans.statuses.'.$s) }}</a>
        @endforeach
    </nav>
    <div class="space-y-3">
        @forelse ($loans as $l)
            <article class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-medium">{{ $l->employee->display_name }} · {{ __('loans.kinds.'.$l->kind) }} · {{ money($l->principal_minor, $l->currency) }} · {{ __('loans.installments') }}: {{ $l->installments }}</p>
                    @include('partials.claim-status', ['status' => $l->status, 'label' => __('loans.statuses.'.$l->status)])
                </div>
                @if ($l->reason)<p class="mt-1 text-sm text-ink-muted">{{ $l->reason }}</p>@endif
                @if ($l->status === 'requested')
                    <form method="POST" action="{{ route('tenant.loans.decide', $l) }}" class="mt-3 grid gap-2 sm:grid-cols-5" novalidate>@csrf
                        <input name="interest" inputmode="decimal" value="0" class="field" aria-label="{{ __('loans.interest') }}" title="{{ __('loans.interest') }}">
                        <input name="start_period" type="month" value="{{ now()->addMonth()->format('Y-m') }}" class="field" aria-label="{{ __('loans.start_period') }}">
                        <input name="note" placeholder="{{ __('loans.note') }}" class="field" aria-label="{{ __('loans.note') }}">
                        <button name="decision" value="approve" class="btn-primary">{{ __('loans.approve') }}</button>
                        <button name="decision" value="reject" class="btn-secondary">{{ __('loans.reject') }}</button>
                    </form>
                @elseif ($l->status === 'approved')
                    <p class="mt-2 text-sm">{{ __('loans.emi') }} {{ money($l->emi_minor, $l->currency) }} · {{ __('loans.outstanding') }} <span class="font-semibold">{{ money($l->outstanding_minor, $l->currency) }}</span> · {{ __('loans.start_period') }} {{ $l->start_period }}</p>
                    <form method="POST" action="{{ route('tenant.loans.repay', $l) }}" class="mt-3 flex gap-2" novalidate>@csrf
                        <label for="amt-{{ $l->id }}" class="sr-only">{{ __('loans.amount') }}</label>
                        <input id="amt-{{ $l->id }}" name="amount" inputmode="decimal" placeholder="0.00" class="field w-40">
                        <button class="btn-secondary">{{ __('loans.repay') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('loans.empty') }}</p>
        @endforelse
    </div>
    {{ $loans->links() }}
</x-layouts.tenant>
