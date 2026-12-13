<x-layouts.platform :title="__('billing.events.title')">
    <x-ui.page-header :title="__('billing.events.title')" :subtitle="__('billing.events.subtitle')" />
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.events.received') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.events.gateway') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.events.type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('billing.events.status') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('billing.events.error') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($events as $e)
                        <tr>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $e->created_at->toDateTimeString() }}</td>
                            <td class="px-4 py-3">{{ __('billing.gateway.names.'.$e->gateway) }}</td>
                            <td class="px-4 py-3"><p>{{ $e->type }}</p><p class="font-mono text-xs text-ink-subtle">{{ $e->event_id }}</p></td>
                            <td class="px-4 py-3"><span class="badge {{ match ($e->status) { 'processed' => 'bg-success/10 text-success', 'failed' => 'bg-danger/10 text-danger', default => 'bg-surface-sunken text-ink-muted' } }}">{{ $e->status }}</span></td>
                            <td class="hidden px-4 py-3 text-xs text-danger md:table-cell">{{ $e->error }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('billing.events.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $events->links() }}
</x-layouts.platform>
