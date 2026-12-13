@php
    $cls = match ($status) {
        'present' => 'bg-success/10 text-success',
        'half_day', 'incomplete' => 'bg-warning/10 text-warning',
        'absent' => 'bg-danger/10 text-danger',
        'on_leave' => 'bg-info/10 text-info',
        'holiday', 'weekly_off' => 'bg-brand/10 text-brand',
        default => 'bg-surface-sunken text-ink-muted',
    };
@endphp
<span class="badge {{ $cls }}">{{ __('attendance.statuses.'.($status ?? 'none')) }}</span>
