<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<title>{{ $invoice->displayNumber() }}</title>
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 11px; color: #0f172a; margin: 0; }
    h1 { font-size: 22px; margin: 0 0 4px; }
    .muted { color: #64748b; }
    .grid { width: 100%; margin-top: 18px; }
    .grid td { vertical-align: top; width: 50%; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 22px; }
    table.items th { text-align: left; border-bottom: 1px solid #cbd5e1; padding: 6px 4px; font-size: 10px; text-transform: uppercase; color: #475569; }
    table.items td { border-bottom: 1px solid #e2e8f0; padding: 6px 4px; }
    .r { text-align: right; }
    .totals td { padding: 4px; }
    .total { font-weight: bold; font-size: 13px; }
    .status { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #e2e8f0; font-size: 10px; text-transform: uppercase; }
    .paid { background: #dcfce7; color: #166534; }
    .void { background: #fee2e2; color: #991b1b; }
</style>
</head>
<body>
@php
    // DomPDF's bundled font lacks some currency glyphs; print the ISO code instead.
    $fmt = fn (int $m) => $invoice->currency.' '.number_format((float) \App\Support\Money::toDecimal($m, $invoice->currency), \App\Support\Money::decimals($invoice->currency));
@endphp
<table class="grid"><tr>
    <td>
        <h1>{{ __('billing.invoice.number') }} {{ $invoice->displayNumber() }}</h1>
        <span class="status {{ $invoice->status === 'paid' ? 'paid' : ($invoice->status === 'void' ? 'void' : '') }}">{{ __('billing.invoice.statuses.'.$invoice->status) }}</span>
    </td>
    <td class="r">
        <strong>{{ $seller['name'] }}</strong><br>
        @if ($seller['address']){!! nl2br(e($seller['address'])) !!}<br>@endif
        @if ($seller['tax_id']){{ $seller['tax_id'] }}<br>@endif
        @if ($seller['email']){{ $seller['email'] }}@endif
    </td>
</tr></table>

<table class="grid"><tr>
    <td>
        <span class="muted">{{ __('billing.invoice.bill_to') }}</span><br>
        <strong>{{ $invoice->bill_to['name'] ?? '' }}</strong><br>
        @foreach (['address', 'email', 'phone'] as $k)
            @if (! empty($invoice->bill_to[$k])){!! nl2br(e($invoice->bill_to[$k])) !!}<br>@endif
        @endforeach
    </td>
    <td class="r">
        <span class="muted">{{ __('billing.invoice.issued') }}:</span> {{ $invoice->issue_date?->toDateString() ?? '—' }}<br>
        <span class="muted">{{ __('billing.invoice.due') }}:</span> {{ $invoice->due_date?->toDateString() ?? '—' }}<br>
        @if ($invoice->period_start)<span class="muted">{{ __('billing.invoice.period') }}:</span> {{ $invoice->period_start->toDateString() }} – {{ $invoice->period_end?->toDateString() ?? '∞' }}@endif
    </td>
</tr></table>

<table class="items">
    <thead><tr><th>{{ __('billing.invoice.description') }}</th><th class="r">{{ __('billing.invoice.quantity') }}</th><th class="r">{{ __('billing.invoice.unit_price') }}</th><th class="r">{{ __('billing.invoice.amount') }}</th></tr></thead>
    <tbody>
        @foreach ($invoice->items as $item)
            <tr><td>{{ $item->description }}</td><td class="r">{{ $item->quantity }}</td><td class="r">{{ $fmt($item->unit_minor) }}</td><td class="r">{{ $fmt($item->amount_minor) }}</td></tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="width: 45%; margin-left: 55%; margin-top: 10px;">
    <tr><td>{{ __('billing.invoice.subtotal') }}</td><td class="r">{{ $fmt($invoice->subtotal_minor) }}</td></tr>
    @if ($invoice->discount_minor > 0)<tr><td>{{ __('billing.invoice.discount') }} ({{ $invoice->coupon_code }})</td><td class="r">-{{ $fmt($invoice->discount_minor) }}</td></tr>@endif
    @if ($invoice->tax_rate_bp > 0)<tr><td>{{ __('billing.invoice.tax_line', ['name' => $invoice->tax_name, 'rate' => rtrim(rtrim(bcdiv((string) $invoice->tax_rate_bp, '100', 2), '0'), '.'), 'inclusive' => $invoice->tax_inclusive ? __('billing.invoice.inclusive') : '']) }}</td><td class="r">{{ $fmt($invoice->tax_minor) }}</td></tr>@endif
    <tr class="total"><td>{{ __('billing.invoice.total') }}</td><td class="r">{{ $fmt($invoice->total_minor) }}</td></tr>
    @if ($invoice->amount_paid_minor > 0)
        <tr><td>{{ __('billing.invoice.paid') }}</td><td class="r">-{{ $fmt($invoice->amount_paid_minor) }}</td></tr>
        <tr class="total"><td>{{ __('billing.invoice.balance') }}</td><td class="r">{{ $fmt($invoice->balanceMinor()) }}</td></tr>
    @endif
</table>

@if ($invoice->payments->isNotEmpty())
    <p style="margin-top: 20px;"><strong>{{ __('billing.invoice.payments') }}</strong></p>
    @foreach ($invoice->payments as $p)
        <p>{{ $p->paid_at->toDateString() }} — {{ __('billing.payment.methods.'.$p->method) }} — {{ $fmt($p->amount_minor) }} ({{ __('billing.invoice.receipt') }} {{ $p->receipt_number }})</p>
    @endforeach
@endif
@if ($invoice->notes)<p style="margin-top: 20px;" class="muted">{!! nl2br(e($invoice->notes)) !!}</p>@endif
</body>
</html>
