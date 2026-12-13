<x-layouts.tenant :title="__('payroll.payslips.title')">
    <x-ui.page-header :title="__('payroll.payslips.title')" />
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($payslips as $p)
            <a href="{{ route('tenant.payslips.show', $p) }}" class="card block p-5 hover:border-brand">
                <p class="text-sm text-ink-muted">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $p->run->period)->translatedFormat('F Y') }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ money($p->net_minor, $p->currency) }}</p>
                <p class="text-xs text-ink-subtle">{{ __('payroll.payslips.net') }}</p>
            </a>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle sm:col-span-2 lg:col-span-3">{{ __('payroll.payslips.empty') }}</p>
        @endforelse
    </div>
    {{ $payslips->links() }}
</x-layouts.tenant>
