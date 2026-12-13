<x-layouts.platform :title="__('billing.invoice.title')">
    <x-ui.page-header :title="__('billing.invoice.title')" :subtitle="__('billing.invoice.subtitle')" />

    <form method="GET" class="flex flex-col gap-2 sm:flex-row" role="search">
        <label for="q" class="sr-only">{{ __('billing.invoice.search') }}</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('billing.invoice.search') }}" class="field sm:max-w-xs">
        <label for="status" class="sr-only">{{ __('billing.invoice.status') }}</label>
        <select id="status" name="status" class="field sm:w-48">
            <option value="">{{ __('billing.invoice.all') }}</option>
            @foreach (['issued', 'partially_paid', 'overdue', 'paid', 'draft', 'void'] as $s)
                <option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ $s === 'overdue' ? __('billing.invoice.overdue') : __('billing.invoice.statuses.'.$s) }}</option>
            @endforeach
        </select>
        <button class="btn-secondary">{{ __('common.filter') }}</button>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.invoice.number') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.invoice.company') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('billing.invoice.kind') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('billing.invoice.due') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('billing.invoice.total') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.invoice.status') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($invoices as $inv)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('platform.invoices.show', $inv) }}" class="font-medium text-brand hover:underline">{{ $inv->displayNumber() }}</a>
                                <p class="text-xs text-ink-subtle">{{ $inv->issue_date?->toDateString() }}</p></td>
                            <td class="px-4 py-3">{{ $inv->tenant?->name }}</td>
                            <td class="hidden px-4 py-3 md:table-cell">{{ __('billing.invoice.kinds.'.$inv->kind) }}</td>
                            <td class="hidden px-4 py-3 md:table-cell">{{ $inv->due_date?->toDateString() ?? '—' }}</td>
                            <td class="px-4 py-3 text-end font-medium">{{ money($inv->total_minor, $inv->currency) }}
                                @if ($inv->isOpen() && $inv->amount_paid_minor > 0)<p class="text-xs text-ink-subtle">{{ __('billing.invoice.balance') }} {{ money($inv->balanceMinor(), $inv->currency) }}</p>@endif</td>
                            <td class="px-4 py-3">@include('partials.invoice-status', ['invoice' => $inv])</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink-subtle">{{ __('billing.invoice.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $invoices->links() }}
</x-layouts.platform>
