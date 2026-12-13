<x-layouts.tenant :title="__('planning.workforce')">
    <x-ui.page-header :title="__('planning.workforce')" :subtitle="__('planning.workforce_help')" />
    @if ($periods->isNotEmpty())
        <nav class="flex flex-wrap gap-2">
            @foreach ($periods as $p)<a href="?period={{ urlencode($p) }}" class="btn-secondary px-3 py-1.5 text-xs {{ $period === $p ? 'border-brand text-brand' : '' }}">{{ $p }}</a>@endforeach
        </nav>
    @endif

    <div class="grid gap-6 {{ $manage ? 'lg:grid-cols-3' : '' }}">
        <div class="card overflow-x-auto {{ $manage ? 'lg:col-span-2' : '' }}">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th class="px-4 py-3 text-start">{{ __('planning.department') }}</th><th class="px-4 py-3 text-end">{{ __('planning.planned') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('planning.actual') }}</th><th class="px-4 py-3 text-end">{{ __('planning.gap') }}</th>
                    @if ($recruiting)<th class="px-4 py-3 text-end">{{ __('planning.open_positions') }}</th><th class="px-4 py-3 text-end">{{ __('planning.requisitions') }}</th>@endif
                    <th class="px-4 py-3 text-end">{{ __('planning.budget') }}</th>@if ($manage)<th></th>@endif</tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($rows as $r)
                        @php $gap = $r['plan']->planned_headcount - $r['actual']; @endphp
                        <tr>
                            <td class="px-4 py-3">{{ $r['plan']->department?->name ?? __('planning.company_wide') }}@if ($r['plan']->notes)<p class="text-xs text-ink-subtle">{{ $r['plan']->notes }}</p>@endif</td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r['plan']->planned_headcount }}</td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r['actual'] }}</td>
                            <td class="px-4 py-3 text-end tabular-nums {{ $gap > 0 ? 'text-warning' : ($gap < 0 ? 'text-danger' : 'text-success') }}">{{ $gap > 0 ? '+'.$gap : $gap }}</td>
                            @if ($recruiting)<td class="px-4 py-3 text-end tabular-nums">{{ $r['openings'] }}</td><td class="px-4 py-3 text-end tabular-nums">{{ $r['requisitions'] }}</td>@endif
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r['plan']->budget_minor !== null ? money($r['plan']->budget_minor, $r['plan']->currency) : '—' }}</td>
                            @if ($manage)<td class="px-4 py-3 text-end"><form method="POST" action="{{ route('tenant.workforce.destroy', $r['plan']->id) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline" aria-label="{{ __('common.delete') }}">×</button></form></td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-ink-subtle">{{ __('planning.no_plans') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($manage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('planning.new_line') }}</h2>
                <form method="POST" action="{{ route('tenant.workforce.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="period" :label="__('planning.period')" :value="$period" :placeholder="__('planning.period_hint')" required />
                    <x-ui.select name="department_id" :label="__('planning.department')" :options="$departments" :placeholder="__('planning.company_wide')" />
                    <x-ui.input name="planned_headcount" type="number" min="0" :label="__('planning.planned')" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input name="currency" maxlength="3" :label="__('planning.currency')" :value="$currency" />
                        <x-ui.input name="budget" inputmode="decimal" :label="__('planning.budget')" />
                    </div>
                    <x-ui.input name="notes" :label="__('planning.notes')" />
                    <button class="btn-primary w-full">{{ __('common.save') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
