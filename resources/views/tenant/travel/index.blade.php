@php
    $line = fn ($t) => $t->from_place.' → '.$t->to_place.' · '.$t->depart_on->format('d M').'–'.$t->return_on->format('d M Y').' · '.__('travel.modes.'.$t->mode);
@endphp
<x-layouts.tenant :title="__('travel.title')">
    <x-ui.page-header :title="__('travel.title')" />

    @if ($pending->isNotEmpty())
        <section class="space-y-3" aria-labelledby="ap-h">
            <h2 id="ap-h" class="font-semibold">{{ __('travel.approvals') }}</h2>
            @foreach ($pending as $t)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $t->employee->display_name }} · {{ $t->number }}</p>
                        <p class="text-sm">{{ money($t->estimated_cost_minor, $t->currency) }}@if ($t->advance_minor) · {{ __('travel.fields.advance') }} {{ money($t->advance_minor, $t->currency) }}@endif</p>
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">{{ $t->purpose }} — {{ $line($t) }}</p>
                    <form method="POST" action="{{ route('tenant.travel.decide', $t) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                        <input name="note" placeholder="{{ __('travel.note') }}" class="field sm:col-span-2" aria-label="{{ __('travel.note') }}">
                        <button name="decision" value="approve" class="btn-primary">{{ __('travel.approve') }}</button>
                        <button name="decision" value="reject" class="btn-secondary">{{ __('travel.reject') }}</button>
                    </form>
                </article>
            @endforeach
        </section>
    @endif

    @if ($finance->isNotEmpty())
        <section class="space-y-3" aria-labelledby="fin-h">
            <h2 id="fin-h" class="font-semibold">{{ __('travel.finance') }}</h2>
            @foreach ($finance as $t)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $t->employee->display_name }} · {{ $t->number }} · {{ $line($t) }}</p>
                        <p class="text-sm">{{ __('travel.fields.advance') }} {{ money($t->advance_minor, $t->currency) }}@if ($t->advance_paid_at) · {{ __('travel.advance_paid_on', ['date' => $t->advance_paid_at->toFormattedDateString()]) }}@endif</p>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($t->advance_minor > 0 && ! $t->advance_paid_at)
                            <form method="POST" action="{{ route('tenant.travel.advance', $t) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('travel.pay_advance') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('tenant.travel.settle', $t) }}" class="flex flex-wrap gap-2" novalidate>@csrf
                            <input name="actual_cost" inputmode="decimal" placeholder="{{ __('travel.fields.actual_cost') }}" class="field w-36 py-1.5" aria-label="{{ __('travel.fields.actual_cost') }}">
                            <input name="settlement_note" placeholder="{{ __('travel.fields.settlement_note') }}" class="field w-56 py-1.5" aria-label="{{ __('travel.fields.settlement_note') }}">
                            <button class="btn-secondary px-3 py-1.5 text-xs">{{ __('travel.settle') }}</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="space-y-3 lg:col-span-2" aria-labelledby="mine-h">
            <h2 id="mine-h" class="font-semibold">{{ __('travel.mine') }}</h2>
            @forelse ($mine as $t)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $t->number }} · {{ $t->purpose }}</p>
                        @include('partials.claim-status', ['status' => $t->status === 'completed' ? 'paid' : $t->status, 'label' => __('travel.statuses.'.$t->status)])
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">{{ $line($t) }} · {{ money($t->estimated_cost_minor, $t->currency) }}</p>
                    @if ($t->decision_note)<p class="mt-1 text-xs text-ink-subtle">{{ $t->decision_note }}</p>@endif
                    @if ($t->status === 'completed' && $t->actual_cost_minor !== null)
                        @php $bal = $t->advance_paid_at ? $t->advance_minor - $t->actual_cost_minor : -$t->actual_cost_minor; @endphp
                        <p class="mt-1 text-sm">{{ __('travel.fields.actual_cost') }} {{ money($t->actual_cost_minor, $t->currency) }} ·
                            {{ $bal > 0 ? __('travel.balance_recover', ['amount' => money($bal, $t->currency)]) : ($bal < 0 ? __('travel.balance_pay', ['amount' => money(-$bal, $t->currency)]) : __('travel.balance_zero')) }}</p>
                    @endif
                    @if (in_array($t->status, ['submitted', 'approved'], true) && ! $t->advance_paid_at)
                        <form method="POST" action="{{ route('tenant.travel.cancel', $t) }}" class="mt-2">@csrf<button class="text-sm text-danger hover:underline">{{ __('travel.cancel') }}</button></form>
                    @endif
                </article>
            @empty
                <p class="card p-6 text-sm text-ink-subtle">{{ __('travel.none') }}</p>
            @endforelse
        </section>

        @if ($me)
            @can('travel.request')
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('travel.new') }}</h2>
                    <form method="POST" action="{{ route('tenant.travel.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.input name="purpose" :label="__('travel.fields.purpose')" required />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input name="from_place" :label="__('travel.fields.from_place')" required />
                            <x-ui.input name="to_place" :label="__('travel.fields.to_place')" required />
                            <x-ui.input name="depart_on" type="date" :label="__('travel.fields.depart_on')" required />
                            <x-ui.input name="return_on" type="date" :label="__('travel.fields.return_on')" required />
                        </div>
                        <x-ui.select name="mode" :label="__('travel.fields.mode')" :options="__('travel.modes')" value="flight" />
                        <div class="grid grid-cols-3 gap-3">
                            <x-ui.input name="currency" maxlength="3" :label="__('travel.fields.currency')" :value="$currency" required />
                            <x-ui.input name="estimated_cost" inputmode="decimal" :label="__('travel.fields.estimated_cost')" />
                            <x-ui.input name="advance" inputmode="decimal" :label="__('travel.fields.advance')" />
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="needs_accommodation" value="1" class="accent-[var(--brand-primary)]"> {{ __('travel.fields.needs_accommodation') }}</label>
                        <button class="btn-primary w-full">{{ __('travel.submit') }}</button>
                    </form>
                </section>
            @endcan
        @endif
    </div>
</x-layouts.tenant>
