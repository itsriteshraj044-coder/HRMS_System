@props(['status'])
@php
    $styles = [
        'active' => 'bg-success/10 text-success',
        'invited' => 'bg-info/10 text-info',
        'suspended' => 'bg-warning/10 text-warning',
        'revoked' => 'bg-danger/10 text-danger',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'badge '.($styles[$status] ?? 'bg-surface-sunken text-ink-muted')]) }}>
    {{ __('users.statuses.'.$status) }}
</span>
