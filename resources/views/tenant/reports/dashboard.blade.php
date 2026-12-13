@php
    $maxHead = max(1, max(array_column($a['months'], 'headcount') ?: [0]));
    $maxMove = max(1, max(array_merge(array_column($a['months'], 'joiners'), array_column($a['months'], 'leavers')) ?: [0]));
    $kpis = array_filter([
        'headcount' => $a['headcount'], 'probation' => $a['probation'], 'notice' => $a['notice'],
        'tenure' => $a['avg_tenure'] ?? '—', 'attrition' => $a['attrition'].'%',
        'on_leave' => $a['on_leave_today'], 'present' => $a['present_today'],
    ], fn ($v) => $v !== null);
@endphp
<x-layouts.tenant :title="__('reports.analytics')">
    <x-ui.page-header :title="__('reports.analytics')" :subtitle="__('reports.scope_note')">
        <x-slot:actions><a href="{{ route('tenant.reports.index') }}" class="btn-secondary">{{ __('reports.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($kpis as $k => $v)
            <div class="card p-4"><p class="text-sm text-ink-muted">{{ __('reports.kpi.'.$k) }}</p><p class="mt-1 text-2xl font-semibold tabular-nums">{{ $v }}</p></div>
        @endforeach
    </div>

    <section class="card p-6" aria-labelledby="tr-h">
        <h2 id="tr-h" class="font-semibold">{{ __('reports.trend') }}</h2>
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[40rem] text-xs">
                <caption class="sr-only">{{ __('reports.trend') }}</caption>
                <thead><tr class="text-ink-muted"><th class="py-1 text-start font-medium">{{ __('reports.month') }}</th><th class="py-1 text-start font-medium">{{ __('reports.kpi.headcount') }}</th><th class="py-1 text-start font-medium">{{ __('reports.joiners') }} / {{ __('reports.leavers') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['months'] as $m)
                        <tr>
                            <th scope="row" class="w-20 py-1 text-start font-normal text-ink-muted">{{ $m['label'] }}</th>
                            <td class="py-1 pe-4"><div class="flex items-center gap-2"><div class="h-3 rounded bg-brand" style="width: {{ max(2, (int) round($m['headcount'] * 100 / $maxHead)) }}%"></div><span class="tabular-nums">{{ $m['headcount'] }}</span></div></td>
                            <td class="py-1"><div class="flex items-center gap-1">
                                <div class="h-3 rounded bg-success" style="width: {{ (int) round($m['joiners'] * 45 / $maxMove) }}%" title="{{ __('reports.joiners') }}"></div><span class="tabular-nums text-success">+{{ $m['joiners'] }}</span>
                                <div class="ms-2 h-3 rounded bg-danger" style="width: {{ (int) round($m['leavers'] * 45 / $maxMove) }}%" title="{{ __('reports.leavers') }}"></div><span class="tabular-nums text-danger">−{{ $m['leavers'] }}</span>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['by_department' => $a['departments'], 'by_gender' => $a['gender']] as $title => $set)
            @php $max = max(1, max($set ?: [0])); $total = max(1, array_sum($set)); @endphp
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('reports.'.$title) }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @forelse ($set as $label => $c)
                        <div class="grid grid-cols-[minmax(6rem,10rem)_1fr_4rem] items-center gap-2"><dt class="truncate">{{ $label }}</dt>
                            <dd class="h-3 rounded bg-surface-sunken"><div class="h-3 rounded bg-brand" style="width: {{ (int) round($c * 100 / $max) }}%"></div></dd>
                            <dd class="text-end tabular-nums">{{ $c }} <span class="text-xs text-ink-subtle">{{ round($c * 100 / $total) }}%</span></dd></div>
                    @empty
                        <p class="text-ink-subtle">{{ __('reports.no_rows') }}</p>
                    @endforelse
                </dl>
            </section>
        @endforeach
    </div>
</x-layouts.tenant>
