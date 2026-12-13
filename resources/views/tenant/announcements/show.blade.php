<x-layouts.tenant :title="$a->title">
    <x-ui.page-header :title="$a->title" :subtitle="$a->publish_at->setTimezone($tz)->format('d M Y H:i').($a->createdBy ? ' · '.__('announcements.by', ['name' => $a->createdBy->name]) : '')">
        <x-slot:actions>
            <a href="{{ route('tenant.announcements.index') }}" class="btn-secondary">{{ __('announcements.title') }}</a>
            @if ($manage)
                <form method="POST" action="{{ route('tenant.announcements.destroy', $a->id) }}">@csrf @method('DELETE')<button class="btn-secondary text-danger">{{ __('announcements.delete') }}</button></form>
            @endif
        </x-slot:actions>
    </x-ui.page-header>
    <article class="card p-6">
        <div class="whitespace-pre-line leading-relaxed">{{ $a->body }}</div>
        @if ($a->requires_acknowledgement)
            <div class="mt-6 border-t border-line pt-4">
                @if ($read?->acknowledged_at)
                    <p class="text-sm text-success">{{ __('announcements.acknowledged_on', ['date' => $read->acknowledged_at->setTimezone($tz)->format('d M Y')]) }}</p>
                @else
                    <form method="POST" action="{{ route('tenant.announcements.acknowledge', $a->id) }}">@csrf<button class="btn-primary">{{ __('announcements.acknowledge') }}</button></form>
                @endif
            </div>
        @endif
        @if ($stats)<p class="mt-4 text-xs text-ink-subtle">{{ __('announcements.stats', $stats) }}</p>@endif
    </article>
</x-layouts.tenant>
