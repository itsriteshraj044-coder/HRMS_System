@php
    $overdue = $invoice->isOverdue();
    $cls = match (true) {
        $overdue => 'bg-danger/10 text-danger',
        $invoice->status === 'paid' => 'bg-success/10 text-success',
        $invoice->status === 'void' => 'bg-surface-sunken text-ink-subtle line-through',
        $invoice->status === 'draft' => 'bg-surface-sunken text-ink-muted',
        default => 'bg-warning/10 text-warning',
    };
@endphp
<span class="badge {{ $cls }}">{{ $overdue ? __('billing.invoice.overdue') : __('billing.invoice.statuses.'.$invoice->status) }}</span>
