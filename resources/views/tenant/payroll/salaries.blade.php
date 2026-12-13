<x-layouts.tenant :title="__('payroll.salary.title')">
    <x-ui.page-header :title="__('payroll.salary.title')" :subtitle="__('payroll.salary.subtitle')" />
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('common.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.salary.monthly_gross') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-end font-medium sm:table-cell">{{ __('payroll.salary.ctc') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('payroll.salary.effective_from') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($employees as $e)
                        @php $s = $current->get($e->id); @endphp
                        <tr>
                            <td class="px-4 py-3"><p class="font-medium">{{ $e->display_name }}</p><p class="text-xs text-ink-subtle">{{ $e->employee_code }} · {{ $e->designation?->name }}</p></td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ $s ? money($s->monthlyTotal('earning'), $s->currency) : '—' }}</td>
                            <td class="hidden px-4 py-3 text-end tabular-nums sm:table-cell">{{ $s ? money($s->annual_ctc_minor, $s->currency) : '—' }}</td>
                            <td class="hidden px-4 py-3 md:table-cell">{{ $s?->effective_from->toDateString() ?? __('payroll.salary.none') }}</td>
                            <td class="px-4 py-3 text-end"><a href="{{ route('tenant.payroll.salary', $e) }}" class="text-sm font-medium text-brand hover:underline">{{ __('payroll.salary.open') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    {{ $employees->links() }}
</x-layouts.tenant>
