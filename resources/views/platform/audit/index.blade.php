<x-layouts.platform :title="__('audit.title')">
    <x-ui.page-header :title="__('audit.title')" :subtitle="__('audit.platform_subtitle')" />

    <form method="GET" class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6">
        <x-ui.input name="tenant" :label="__('audit.filters.tenant')" :value="$filters['tenant'] ?? ''" />
        <x-ui.input name="event" :label="__('audit.filters.event')" :value="$filters['event'] ?? ''" />
        <div class="space-y-1.5">
            <label for="actor" class="block text-sm font-medium">{{ __('audit.filters.actor') }}</label>
            <select id="actor" name="actor" class="field">
                <option value="">{{ __('audit.filters.any') }}</option>
                @foreach (['user', 'platform_admin', 'system'] as $a)<option value="{{ $a }}" @selected(($filters['actor'] ?? '') === $a)>{{ __('audit.actors.'.$a) }}</option>@endforeach
            </select>
        </div>
        <x-ui.input name="from" type="date" :label="__('audit.filters.from')" :value="$filters['from'] ?? ''" />
        <x-ui.input name="to" type="date" :label="__('audit.filters.to')" :value="$filters['to'] ?? ''" />
        <div class="flex items-end"><button class="btn-secondary w-full">{{ __('audit.filters.apply') }}</button></div>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-line bg-surface-sunken/60 text-xs uppercase tracking-wide text-ink-subtle">
                    <tr>
                        @foreach (['when', 'workspace', 'actor', 'event', 'details'] as $c)<th scope="col" class="px-4 py-3 text-start font-medium">{{ __('audit.columns.'.$c) }}</th>@endforeach
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium lg:table-cell">{{ __('audit.columns.ip') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($logs as $log)
                        @include('partials.audit-row', [
                            'log' => $log,
                            'workspace' => $log->tenant_id ? ($tenantNames[$log->tenant_id] ?? '#'.$log->tenant_id) : '—',
                            'actorLabel' => __('audit.actors.'.($log->actor_type ?? 'system')).($log->actor_id ? ' #'.$log->actor_id : ''),
                        ])
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink-subtle">{{ __('audit.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $logs->links() }}
</x-layouts.platform>
