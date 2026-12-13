@php
    $cls = match ($status) {
        'approved', 'reimbursed', 'paid', 'closed', 'accepted', 'hired', 'open', 'completed' => 'bg-success/10 text-success',
        'submitted', 'requested', 'pending', 'scheduled', 'sent', 'in_progress' => 'bg-warning/10 text-warning',
        'rejected', 'declined', 'cancelled', 'expired' => 'bg-danger/10 text-danger',
        default => 'bg-surface-sunken text-ink-muted',
    };
@endphp
<span class="badge {{ $cls }}">{{ $label }}</span>
