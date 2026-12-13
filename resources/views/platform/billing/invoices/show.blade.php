<x-layouts.platform :title="$invoice->displayNumber()">
    @php $canManage = auth('platform')->user()->can('billing.manage'); @endphp
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm text-ink-subtle"><a href="{{ route('platform.invoices.index') }}" class="hover:text-brand">{{ __('billing.invoice.title') }}</a> /
                <a href="{{ route('platform.tenants.subscription', $invoice->tenant) }}" class="hover:text-brand">{{ $invoice->tenant->name }}</a></p>
            <h1 class="flex flex-wrap items-center gap-3 text-2xl font-semibold tracking-tight">{{ $invoice->displayNumber() }} @include('partials.invoice-status', ['invoice' => $invoice])</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('platform.invoices.pdf', $invoice) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('billing.invoice.download') }}</a>
            @if ($canManage && $invoice->status === 'draft')
                <form method="POST" action="{{ route('platform.invoices.issue', $invoice) }}">@csrf<button class="btn-primary">{{ __('billing.invoice.issue') }}</button></form>
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">@include('partials.invoice-body')</section>

        @if ($canManage)
            <div class="space-y-6">
                @if ($invoice->isOpen())
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('billing.invoice.record_payment') }}</h2>
                        <form method="POST" action="{{ route('platform.invoices.payments.store', $invoice) }}" class="mt-4 space-y-3" novalidate>
                            @csrf
                            <x-ui.select name="method" :label="__('billing.invoice.method')" :options="collect(\App\Models\Payment::MANUAL_METHODS)->mapWithKeys(fn ($m) => [$m => __('billing.payment.methods.'.$m)])->all()" />
                            <x-ui.input name="amount" inputmode="decimal" :label="__('billing.invoice.amount').' ('.$invoice->currency.')'" :value="money_input($invoice->balanceMinor(), $invoice->currency)" required />
                            <x-ui.input name="paid_at" type="date" :label="__('billing.invoice.paid_at')" :value="now()->toDateString()" required />
                            <x-ui.input name="reference" :label="__('billing.invoice.reference')" />
                            <x-ui.textarea name="notes" :label="__('common.notes')" rows="2" />
                            @error('invoice')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                            <button class="btn-primary w-full">{{ __('billing.invoice.record_payment') }}</button>
                        </form>
                    </section>
                @endif
                @if (in_array($invoice->status, ['draft', 'issued'], true) && $invoice->amount_paid_minor === 0)
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('billing.invoice.void') }}</h2>
                        <form method="POST" action="{{ route('platform.invoices.void', $invoice) }}" class="mt-4 space-y-3" novalidate>
                            @csrf
                            <x-ui.input name="reason" :label="__('billing.invoice.void_reason')" required />
                            <button class="btn-danger w-full">{{ __('billing.invoice.void') }}</button>
                        </form>
                    </section>
                @endif
                @if ($invoice->status === 'void')
                    <p class="card p-4 text-sm text-ink-muted">{{ __('billing.invoice.void_reason') }}: {{ $invoice->void_reason }}</p>
                @endif
            </div>
        @endif
    </div>
</x-layouts.platform>
