<x-layouts.tenant :title="__('settings.security.title')">
    <x-ui.page-header :title="__('settings.security.title')" :subtitle="__('settings.security.subtitle')" />

    <section class="card max-w-3xl p-6" aria-labelledby="support-h">
        <h2 id="support-h" class="font-semibold">{{ __('support.title') }}</h2>
        <p class="mt-1 text-sm text-ink-muted">{{ __('support.tenant_help') }}</p>
        @error('grant') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
        <ul class="mt-4 divide-y divide-line">
            @forelse ($grants as $g)
                @php $state = $g->displayStatus(); @endphp
                <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">{{ $g->platformAdmin?->name }} <span class="font-normal text-ink-subtle">· {{ $g->platformAdmin?->email }}</span></p>
                        <p class="text-sm text-ink-muted">“{{ $g->reason }}” · {{ __('support.minutes', ['count' => $g->duration_minutes]) }}</p>
                        @if ($state === 'approved')
                            <p class="text-xs text-success">{{ __('support.active_until', ['time' => $g->expires_at->toDayDateTimeString().' UTC']) }}</p>
                        @endif
                    </div>
                    <span class="badge bg-surface-sunken text-ink-muted">{{ __('support.statuses.'.$state) }}</span>
                    <div class="flex gap-2">
                        @if ($state === 'pending')
                            <form method="POST" action="{{ route('tenant.support.approve', $g) }}">@csrf<button class="btn-primary px-3 py-1.5 text-xs">{{ __('support.approve') }}</button></form>
                            <form method="POST" action="{{ route('tenant.support.deny', $g) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('support.deny') }}</button></form>
                        @elseif ($state === 'approved')
                            <form method="POST" action="{{ route('tenant.support.revoke', $g) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs text-danger">{{ __('support.revoke') }}</button></form>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-3 text-sm text-ink-subtle">{{ __('support.none') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.tenant>
