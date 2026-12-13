{{-- Shared invoice detail (platform + tenant). --}}
<div class="grid gap-6 sm:grid-cols-2">
    <div>
        <p class="text-xs font-medium uppercase tracking-wide text-ink-subtle">{{ __('billing.invoice.from') }}</p>
        <p class="mt-1 font-medium">{{ config('billing.seller.name') }}</p>
        @if (config('billing.seller.address'))<p class="whitespace-pre-line text-sm text-ink-muted">{{ config('billing.seller.address') }}</p>@endif
        @if (config('billing.seller.tax_id'))<p class="text-sm text-ink-muted">{{ config('billing.seller.tax_id') }}</p>@endif
    </div>
    <div>
        <p class="text-xs font-medium uppercase tracking-wide text-ink-subtle">{{ __('billing.invoice.bill_to') }}</p>
        <p class="mt-1 font-medium">{{ $invoice->bill_to['name'] ?? '' }}</p>
        @foreach (['address', 'email', 'phone'] as $k)
            @if (! empty($invoice->bill_to[$k]))<p class="whitespace-pre-line text-sm text-ink-muted">{{ $invoice->bill_to[$k] }}</p>@endif
        @endforeach
    </div>
</div>
<dl class="mt-6 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
    <div><dt class="text-ink-subtle">{{ __('billing.invoice.issued') }}</dt><dd class="font-medium">{{ $invoice->issue_date?->toDateString() ?? '—' }}</dd></div>
    <div><dt class="text-ink-subtle">{{ __('billing.invoice.due') }}</dt><dd class="font-medium">{{ $invoice->due_date?->toDateString() ?? '—' }}</dd></div>
    <div><dt class="text-ink-subtle">{{ __('billing.invoice.period') }}</dt><dd class="font-medium">{{ $invoice->period_start ? $invoice->period_start->toDateString().' → '.($invoice->period_end?->toDateString() ?? '∞') : '—' }}</dd></div>
    <div><dt class="text-ink-subtle">{{ __('billing.invoice.kind') }}</dt><dd class="font-medium">{{ __('billing.invoice.kinds.'.$invoice->kind) }}</dd></div>
</dl>
<div class="mt-6 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="table-head"><tr>
            <th scope="col" class="px-3 py-2 text-start font-medium">{{ __('billing.invoice.description') }}</th>
            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('billing.invoice.quantity') }}</th>
            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('billing.invoice.unit_price') }}</th>
            <th scope="col" class="px-3 py-2 text-end font-medium">{{ __('billing.invoice.amount') }}</th>
        </tr></thead>
        <tbody class="divide-y divide-line">
            @foreach ($invoice->items as $item)
                <tr>
                    <td class="px-3 py-2">{{ $item->description }}</td>
                    <td class="px-3 py-2 text-end">{{ $item->quantity }}</td>
                    <td class="px-3 py-2 text-end">{{ money($item->unit_minor, $invoice->currency) }}</td>
                    <td class="px-3 py-2 text-end">{{ money($item->amount_minor, $invoice->currency) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="text-sm">
            <tr><td colspan="3" class="px-3 pt-4 text-end text-ink-muted">{{ __('billing.invoice.subtotal') }}</td><td class="px-3 pt-4 text-end">{{ money($invoice->subtotal_minor, $invoice->currency) }}</td></tr>
            @if ($invoice->discount_minor > 0)
                <tr><td colspan="3" class="px-3 text-end text-ink-muted">{{ __('billing.invoice.discount') }} ({{ $invoice->coupon_code }})</td><td class="px-3 text-end">-{{ money($invoice->discount_minor, $invoice->currency) }}</td></tr>
            @endif
            @if ($invoice->tax_rate_bp > 0)
                <tr><td colspan="3" class="px-3 text-end text-ink-muted">{{ __('billing.invoice.tax_line', ['name' => $invoice->tax_name, 'rate' => rtrim(rtrim(bcdiv((string) $invoice->tax_rate_bp, '100', 2), '0'), '.'), 'inclusive' => $invoice->tax_inclusive ? __('billing.invoice.inclusive') : '']) }}</td><td class="px-3 text-end">{{ money($invoice->tax_minor, $invoice->currency) }}</td></tr>
            @endif
            <tr class="font-semibold"><td colspan="3" class="px-3 pt-2 text-end">{{ __('billing.invoice.total') }}</td><td class="px-3 pt-2 text-end">{{ money($invoice->total_minor, $invoice->currency) }}</td></tr>
            @if ($invoice->amount_paid_minor > 0)
                <tr><td colspan="3" class="px-3 text-end text-ink-muted">{{ __('billing.invoice.paid') }}</td><td class="px-3 text-end">-{{ money($invoice->amount_paid_minor, $invoice->currency) }}</td></tr>
                <tr class="font-semibold"><td colspan="3" class="px-3 text-end">{{ __('billing.invoice.balance') }}</td><td class="px-3 text-end">{{ money($invoice->balanceMinor(), $invoice->currency) }}</td></tr>
            @endif
        </tfoot>
    </table>
</div>
@if ($invoice->notes)<p class="mt-6 whitespace-pre-line text-sm text-ink-muted">{{ $invoice->notes }}</p>@endif

<h3 class="mt-8 font-semibold">{{ __('billing.invoice.payments') }}</h3>
@forelse ($invoice->payments as $p)
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line px-4 py-2 text-sm">
        <span>{{ $p->paid_at->toDateString() }} · {{ __('billing.payment.methods.'.$p->method) }} @if ($p->reference)· <span class="text-ink-subtle">{{ $p->reference }}</span>@endif</span>
        <span class="font-medium">{{ money($p->amount_minor, $p->currency) }} <span class="text-xs text-ink-subtle">{{ __('billing.invoice.receipt') }} {{ $p->receipt_number }}</span></span>
    </div>
@empty
    <p class="mt-2 text-sm text-ink-subtle">{{ __('billing.invoice.no_payments') }}</p>
@endforelse
