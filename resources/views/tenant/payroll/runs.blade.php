<x-layouts.tenant :title="__('payroll.runs.title')">
    <x-ui.page-header :title="__('payroll.runs.title')" :subtitle="__('payroll.runs.subtitle')" />
    <p class="text-xs text-ink-subtle">{{ __('payroll.disclaimer') }}</p>

    @can('payroll.manage')
        <form method="POST" action="{{ route('tenant.payroll.runs.store') }}" class="card flex flex-col gap-3 p-5 sm:flex-row sm:items-end" novalidate>@csrf
            <x-ui.input name="period" type="month" :label="__('payroll.runs.period')" :value="now()->format('Y-m')" required />
            <x-ui.input name="currency" maxlength="3" :label="__('payroll.runs.currency')" :value="$currency" required />
            <button class="btn-primary">{{ __('payroll.runs.new') }}</button>
        </form>
    @endcan

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('payroll.runs.period') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.employees') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.gross') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.net') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('payroll.runs.status') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($runs as $r)
                        <tr>
                            <td class="px-4 py-3"><a href="{{ route('tenant.payroll.runs.show', $r) }}" class="font-medium text-brand hover:underline">{{ $r->period }}</a> <span class="text-xs text-ink-subtle">{{ $r->currency }}</span></td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r->employee_count }}</td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ money($r->gross_minor, $r->currency) }}</td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ money($r->net_minor, $r->currency) }}</td>
                            <td class="px-4 py-3"><span class="badge {{ match ($r->status) { 'paid' => 'bg-success/10 text-success', 'approved' => 'bg-info/10 text-info', 'cancelled' => 'bg-surface-sunken text-ink-subtle', default => 'bg-warning/10 text-warning' } }}">{{ __('payroll.runs.statuses.'.$r->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('payroll.runs.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $runs->links() }}
</x-layouts.tenant>
