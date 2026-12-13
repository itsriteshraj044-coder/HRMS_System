@php
    $cls = match ($status) {
        'active' => 'bg-success/10 text-success',
        'probation' => 'bg-info/10 text-info',
        'notice' => 'bg-warning/10 text-warning',
        default => 'bg-surface-sunken text-ink-muted',
    };
@endphp
<span class="badge {{ $cls }}">{{ __('employees.statuses.'.$status) }}</span>
