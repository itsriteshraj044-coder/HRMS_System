@php
    $items = collect($payslip->items);
    $snap = $payslip->employee_snapshot;
@endphp
<x-layouts.tenant :title="__('payroll.payslips.for', ['period' => $payslip->run->period])">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <x-ui.page-header :title="__('payroll.payslips.for', ['period' => $payslip->run->period])" :subtitle="$snap['name'].' · '.$snap['code']" />
        <a href="{{ route('tenant.payslips.pdf', $payslip) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('payroll.payslips.download') }}</a>
    </div>
    <section class="card max-w-3xl p-6">
        <dl class="grid gap-3 text-sm sm:grid-cols-3">
            <div><dt class="text-ink-subtle">{{ __('employees.fields.department_id') }}</dt><dd>{{ $snap['department'] ?? '—' }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('employees.fields.designation_id') }}</dt><dd>{{ $snap['designation'] ?? '—' }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('employees.fields.bank_account_number') }}</dt><dd class="font-mono">{{ $snap['account'] ?? '—' }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.working_days') }}</dt><dd>{{ $payslip->working_days }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.payable_days') }}</dt><dd>{{ $payslip->payable_days }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.lop_days') }}</dt><dd>{{ $payslip->lop_days }}</dd></div>
        </dl>
        <div class="mt-6 grid gap-6 sm:grid-cols-2">
            @foreach (['earning' => 'earnings', 'deduction' => 'deductions'] as $type => $label)
                <div>
                    <h2 class="text-sm font-semibold">{{ __('payroll.payslips.'.$label) }}</h2>
                    <table class="mt-2 w-full text-sm"><tbody class="divide-y divide-line">
                        @forelse ($items->where('type', $type) as $i)
                            <tr><td class="py-1.5">{{ $i['name'] }}</td><td class="py-1.5 text-end tabular-nums">{{ money($i['amount_minor'], $payslip->currency) }}</td></tr>
                        @empty
                            <tr><td class="py-1.5 text-ink-subtle">—</td></tr>
                        @endforelse
                    </tbody></table>
                </div>
            @endforeach
        </div>
        <dl class="mt-6 grid gap-3 border-t border-line pt-4 text-sm sm:grid-cols-3">
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.gross') }}</dt><dd class="font-semibold">{{ money($payslip->gross_minor, $payslip->currency) }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.total_deductions') }}</dt><dd class="font-semibold">{{ money($payslip->deductions_minor, $payslip->currency) }}</dd></div>
            <div><dt class="text-ink-subtle">{{ __('payroll.payslips.net') }}</dt><dd class="text-xl font-semibold">{{ money($payslip->net_minor, $payslip->currency) }}</dd></div>
        </dl>
        @if ($items->where('type', 'employer_contribution')->isNotEmpty())
            <p class="mt-4 text-xs text-ink-subtle">{{ __('payroll.payslips.employer') }}: {{ $items->where('type', 'employer_contribution')->map(fn ($i) => $i['name'].' '.money($i['amount_minor'], $payslip->currency))->implode(', ') }}</p>
        @endif
    </section>
</x-layouts.tenant>
