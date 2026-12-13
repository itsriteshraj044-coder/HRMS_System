@props(['status'])
@php
    $value = $status instanceof \App\Enums\TenantStatus ? $status->value : $status;
    $styles = [
        'active' => 'bg-success/10 text-success',
        'trial' => 'bg-info/10 text-info',
        'pending' => 'bg-surface-sunken text-ink-muted',
        'suspended' => 'bg-warning/10 text-warning',
        'expired' => 'bg-danger/10 text-danger',
        'archived' => 'bg-ink/10 text-ink-muted',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'badge '.($styles[$value] ?? 'bg-surface-sunken text-ink-muted')]) }}>{{ __('tenancy.status.'.$value) }}</span>
