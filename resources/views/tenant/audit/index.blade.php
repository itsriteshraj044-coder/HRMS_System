<x-layouts.tenant :title="__('audit.title')">
    <x-ui.page-header :title="__('audit.title')" :subtitle="__('audit.tenant_subtitle')" />

    <form method="GET" class="card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.input name="event" :label="__('audit.filters.event')" :value="$filters['event'] ?? ''" />
        <x-ui.input name="from" type="date" :label="__('audit.filters.from')" :value="$filters['from'] ?? ''" />
        <x-ui.input name="to" type="date" :label="__('audit.filters.to')" :value="$filters['to'] ?? ''" />
        <div class="flex items-end"><button class="btn-secondary w-full">{{ __('audit.filters.apply') }}</button></div>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-line bg-surface-sunken/60 text-xs uppercase tracking-wide text-ink-subtle">
                    <tr>
                        @foreach (['when', 'actor', 'event', 'details'] as $c)<th scope="col" class="px-4 py-3 text-start font-medium">{{ __('audit.columns.'.$c) }}</th>@endforeach
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium lg:table-cell">{{ __('audit.columns.ip') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($logs as $log)
                        @include('partials.audit-row', [
                            'log' => $log,
                            'actorLabel' => match ($log->actor_type) {
                                'user' => $users[$log->actor_id] ?? __('audit.actors.user'),
                                'platform_admin' => __('audit.platform_support'),
                                default => __('audit.actors.system'),
                            },
                        ])
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('audit.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $logs->links() }}
</x-layouts.tenant>
