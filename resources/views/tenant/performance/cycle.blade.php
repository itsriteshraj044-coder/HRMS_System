@php $total = $counts->sum(); @endphp
<x-layouts.tenant :title="$cycle->name">
    <x-ui.page-header :title="$cycle->name" :subtitle="__('performance.period', ['from' => $cycle->period_start->toFormattedDateString(), 'to' => $cycle->period_end->toFormattedDateString()])">
        <x-slot:actions>
            <a href="{{ route('tenant.performance.cycles') }}" class="btn-secondary">{{ __('performance.cycles') }}</a>
            @include('partials.claim-status', ['status' => $cycle->status === 'active' ? 'open' : ($cycle->status === 'closed' ? 'closed' : 'draft'), 'label' => __('performance.cycle_statuses.'.$cycle->status)])
            @if ($cycle->status === 'active')
                <form method="POST" action="{{ route('tenant.performance.cycles.close', $cycle->id) }}">@csrf<button class="btn-secondary">{{ __('performance.close') }}</button></form>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($cycle->status === 'draft')
        <section class="card p-6">
            <p class="text-sm text-ink-muted">{{ __('performance.launch_help') }}</p>
            <form method="POST" action="{{ route('tenant.performance.cycles.launch', $cycle->id) }}" class="mt-3 flex flex-wrap items-end gap-3" novalidate>@csrf
                <div class="w-64"><x-ui.select name="department_id" :label="__('performance.department')" :options="$departments" :placeholder="__('performance.all_departments')" /></div>
                <button class="btn-primary">{{ __('performance.launch') }}</button>
            </form>
        </section>
    @else
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach (['self_pending', 'manager_pending', 'completed'] as $s)
                <a href="?status={{ $s }}" class="card p-4 transition hover:border-brand {{ $status === $s ? 'border-brand' : '' }}">
                    <p class="text-sm text-ink-muted">{{ __('performance.statuses.'.$s) }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $counts[$s] ?? 0 }}</p>
                </a>
            @endforeach
        </div>

        @if ($ratings->isNotEmpty())
            <section class="card p-6" aria-labelledby="dist-h">
                <h2 id="dist-h" class="font-semibold">{{ __('performance.distribution') }}</h2>
                @php $maxR = max(1, $ratings->max()); @endphp
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach ($cycle->scale() as $value => $label)
                        <div class="grid grid-cols-[12rem_1fr_3rem] items-center gap-3">
                            <dt class="text-ink-muted">{{ $label }}</dt>
                            <dd class="h-3 rounded bg-surface-sunken"><div class="h-3 rounded bg-brand" style="width: {{ (int) round(($ratings[$value] ?? 0) * 100 / $maxR) }}%"></div></dd>
                            <dd class="text-end tabular-nums">{{ $ratings[$value] ?? 0 }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif

        <div class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th class="px-4 py-3 text-start">{{ __('performance.employee') }}</th><th class="px-4 py-3 text-start">{{ __('performance.department') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('performance.reviewer') }}</th><th class="px-4 py-3 text-start">{{ __('performance.status') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('performance.rating') }}</th></tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($reviews as $r)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('tenant.performance.reviews.show', $r->id) }}" class="font-medium text-brand hover:underline">{{ $r->employee->display_name }}</a></td>
                            <td class="px-4 py-3">{{ $r->employee->department?->name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $r->reviewer?->display_name ?? '—' }}</td>
                            <td class="px-4 py-3">{{ __('performance.statuses.'.$r->status) }}</td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r->manager_rating ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('performance.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $reviews->links() }}
    @endif
</x-layouts.tenant>
