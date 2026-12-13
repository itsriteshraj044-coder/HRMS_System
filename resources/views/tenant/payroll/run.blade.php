<x-layouts.tenant :title="__('payroll.runs.title').' '.$run->period">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm text-ink-subtle"><a href="{{ route('tenant.payroll.runs') }}" class="hover:text-brand">{{ __('payroll.runs.title') }}</a> /</p>
            <h1 class="flex items-center gap-3 text-2xl font-semibold tracking-tight">{{ $run->period }} <span class="text-base text-ink-subtle">{{ $run->currency }}</span>
                <span class="badge bg-surface-sunken text-ink-muted">{{ __('payroll.runs.statuses.'.$run->status) }}</span></h1>
        </div>
        @can('payroll.manage')
            <div class="flex flex-wrap gap-2">
                @if ($run->isEditable())
                    <form method="POST" action="{{ route('tenant.payroll.runs.action', $run) }}">@csrf<input type="hidden" name="action" value="process"><button class="btn-primary">{{ __('payroll.runs.actions.process') }}</button></form>
                @endif
                @if ($run->status === 'processed')
                    @can('payroll.approve')<form method="POST" action="{{ route('tenant.payroll.runs.action', $run) }}">@csrf<input type="hidden" name="action" value="approve"><button class="btn-secondary">{{ __('payroll.runs.actions.approve') }}</button></form>@endcan
                @endif
                @if ($run->status === 'approved')
                    @can('payroll.approve')<form method="POST" action="{{ route('tenant.payroll.runs.action', $run) }}">@csrf<input type="hidden" name="action" value="paid"><button class="btn-primary">{{ __('payroll.runs.actions.paid') }}</button></form>@endcan
                @endif
                @if (in_array($run->status, ['approved', 'paid'], true))
                    <a href="{{ route('tenant.payroll.runs.bank', $run) }}" class="btn-secondary"><i data-lucide="file-down" class="size-4"></i>{{ __('payroll.runs.bank_file') }}</a>
                @endif
                @if (in_array($run->status, ['processed', 'approved', 'paid'], true))
                    @can('payroll.manage')<a href="{{ route('tenant.payroll.runs.journal', $run) }}" class="btn-secondary"><i data-lucide="file-down" class="size-4"></i>{{ __('payroll.journal.export') }}</a>@endcan
                @endif
                @unless (in_array($run->status, ['paid', 'cancelled'], true))
                    <form method="POST" action="{{ route('tenant.payroll.runs.action', $run) }}">@csrf<input type="hidden" name="action" value="cancel"><button class="btn-secondary text-danger">{{ __('payroll.runs.actions.cancel') }}</button></form>
                @endunless
            </div>
        @endcan
    </div>

    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach (['employees' => $run->employee_count, 'gross' => money($run->gross_minor, $run->currency), 'deductions' => money($run->deductions_minor, $run->currency), 'net' => money($run->net_minor, $run->currency), 'employer_cost' => money($run->employer_cost_minor, $run->currency)] as $k => $val)
            <div class="card p-4"><dt class="text-xs text-ink-subtle">{{ __('payroll.runs.'.$k) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $val }}</dd></div>
        @endforeach
    </dl>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <h2 class="px-6 pt-5 font-semibold">{{ __('payroll.runs.payslips') }}</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('common.name') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.days') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.gross') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.deductions') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('payroll.runs.net') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($payslips as $p)
                            <tr>
                                <td class="px-4 py-3"><a href="{{ route('tenant.payslips.show', $p) }}" class="font-medium text-brand hover:underline">{{ $p->employee_snapshot['name'] }}</a><p class="text-xs text-ink-subtle">{{ $p->employee_snapshot['code'] }}</p></td>
                                <td class="px-4 py-3 text-end tabular-nums">{{ $p->payable_days }} / {{ $p->working_days }}@if ((float) $p->lop_days > 0)<span class="block text-xs text-danger">{{ __('payroll.runs.lop') }} {{ $p->lop_days }}</span>@endif</td>
                                <td class="px-4 py-3 text-end tabular-nums">{{ money($p->gross_minor, $p->currency) }}</td>
                                <td class="px-4 py-3 text-end tabular-nums">{{ money($p->deductions_minor, $p->currency) }}</td>
                                <td class="px-4 py-3 text-end font-medium tabular-nums {{ $p->net_minor < 0 ? 'text-danger' : '' }}">{{ money($p->net_minor, $p->currency) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-ink-subtle">{{ __('payroll.runs.no_payslips') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('payroll.adjustments.title') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('payroll.adjustments.help') }}</p>
            <ul class="mt-3 divide-y divide-line text-sm">
                @forelse ($adjustments as $a)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>{{ $a->employee?->display_name }} · {{ $a->label }} <span class="text-xs {{ $a->type === 'earning' ? 'text-success' : 'text-danger' }}">{{ $a->type === 'earning' ? '+' : '−' }}{{ money($a->amount_minor, $run->currency) }}</span></span>
                        @if ($run->isEditable())
                            @can('payroll.manage')<form method="POST" action="{{ route('tenant.payroll.adjustments.destroy', [$run, $a->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button></form>@endcan
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-ink-subtle">{{ __('payroll.adjustments.empty') }}</li>
                @endforelse
            </ul>
            @if ($run->isEditable())
                @can('payroll.manage')
                    <form method="POST" action="{{ route('tenant.payroll.adjustments.store', $run) }}" class="mt-4 space-y-3 border-t border-line pt-4" novalidate>@csrf
                        <x-ui.select name="employee_id" :label="__('payroll.adjustments.employee')" :options="$employees->all()" />
                        <x-ui.select name="type" :label="__('payroll.adjustments.type')" :options="['earning' => __('payroll.types.earning'), 'deduction' => __('payroll.types.deduction')]" />
                        <x-ui.input name="label" :label="__('payroll.adjustments.label')" required />
                        <x-ui.input name="amount" inputmode="decimal" :label="__('payroll.adjustments.amount')" required />
                        <button class="btn-secondary w-full">{{ __('payroll.adjustments.add') }}</button>
                    </form>
                @endcan
            @endif
        </section>
    </div>
</x-layouts.tenant>
