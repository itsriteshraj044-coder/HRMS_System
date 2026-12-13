<x-layouts.tenant :title="__('grievances.title')">
    <x-ui.page-header :title="__('grievances.title')" />
    <p class="card p-4 text-sm text-ink-muted">{{ __('grievances.confidential') }}</p>

    @if ($manage && $cases)
        <section class="space-y-3" aria-labelledby="cases-h">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="cases-h" class="font-semibold">{{ __('grievances.cases') }}</h2>
                <nav class="flex flex-wrap gap-2">
                    <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('grievances.all_open') }}</a>
                    @foreach (['resolved', 'closed', 'rejected'] as $s)<a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('grievances.statuses.'.$s) }}</a>@endforeach
                </nav>
            </div>
            <div class="card overflow-x-auto">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @forelse ($cases as $g)
                            <tr>
                                <td class="px-4 py-3"><a href="{{ route('tenant.grievances.show', $g) }}" class="font-medium text-brand hover:underline">{{ $g->number }} — {{ $g->subject }}</a>
                                    <p class="text-xs text-ink-subtle">{{ __('grievances.categories.'.$g->category) }} · {{ $g->employee->display_name }} · {{ $g->created_at->toFormattedDateString() }}</p></td>
                                <td class="px-4 py-3 text-ink-muted">{{ $g->assignee?->name ?? __('grievances.unassigned') }}</td>
                                <td class="px-4 py-3 text-end"><span class="badge bg-surface-sunken text-ink-muted">{{ __('grievances.statuses.'.$g->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td class="px-4 py-10 text-center text-ink-subtle">{{ __('grievances.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $cases->links() }}
        </section>
    @endif

    @if ($me)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card p-6 lg:col-span-2" aria-labelledby="mine-h">
                <h2 id="mine-h" class="font-semibold">{{ __('grievances.mine') }}</h2>
                <ul class="mt-3 divide-y divide-line">
                    @forelse ($mine as $g)
                        <li class="flex items-center justify-between gap-3 py-3 text-sm">
                            <a href="{{ route('tenant.grievances.show', $g) }}" class="text-brand hover:underline">{{ $g->number }} — {{ $g->subject }}</a>
                            <span class="badge bg-surface-sunken text-ink-muted">{{ __('grievances.statuses.'.$g->status) }}</span>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-ink-subtle">{{ __('grievances.none') }}</li>
                    @endforelse
                </ul>
            </section>
            @can('grievances.submit')
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('grievances.raise') }}</h2>
                    <form method="POST" action="{{ route('tenant.grievances.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.select name="category" :label="__('grievances.fields.category')" :options="__('grievances.categories')" />
                        <x-ui.input name="subject" :label="__('grievances.fields.subject')" required />
                        <x-ui.textarea name="description" :label="__('grievances.fields.description')" rows="6" required />
                        <x-ui.input name="against" :label="__('grievances.fields.against')" />
                        <x-ui.input name="incident_date" type="date" :label="__('grievances.fields.incident_date')" />
                        <button class="btn-primary w-full">{{ __('grievances.submit') }}</button>
                    </form>
                </section>
            @endcan
        </div>
    @endif
</x-layouts.tenant>
