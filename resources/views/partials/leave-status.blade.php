@php
    $cls = match ($status) {
        'approved' => 'bg-success/10 text-success',
        'pending' => 'bg-warning/10 text-warning',
        'rejected' => 'bg-danger/10 text-danger',
        default => 'bg-surface-sunken text-ink-muted',
    };
@endphp
<span class="badge {{ $cls }}">{{ __('leave.statuses.'.$status) }}</span>
