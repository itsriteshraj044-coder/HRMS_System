<x-layouts.tenant :title="$invoice->number">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm text-ink-subtle"><a href="{{ route('tenant.billing.index') }}" class="hover:text-brand">{{ __('billing.title') }}</a> /</p>
            <h1 class="flex flex-wrap items-center gap-3 text-2xl font-semibold tracking-tight">{{ $invoice->number }} @include('partials.invoice-status', ['invoice' => $invoice])</h1>
        </div>
        <a href="{{ route('tenant.billing.invoices.pdf', $invoice) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('billing.invoice.download') }}</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">@include('partials.invoice-body')</section>
        @if ($invoice->isOpen())
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('billing.invoice.pay_online') }}</h2>
                <p class="mt-1 text-2xl font-semibold">{{ money($invoice->balanceMinor(), $invoice->currency) }}</p>
                @error('gateway')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
                @can('company.billing.pay')
                    <div class="mt-4 space-y-2">
                        @foreach ($gateways as $g)
                            <form method="POST" action="{{ route('tenant.billing.checkout', $invoice) }}">@csrf
                                <input type="hidden" name="gateway" value="{{ $g->key() }}">
                                <button class="btn-primary w-full">{{ __('billing.invoice.pay_with', ['gateway' => __('billing.gateway.names.'.$g->key())]) }}</button>
                            </form>
                        @endforeach
                    </div>
                @endcan
                <p class="mt-4 text-xs text-ink-subtle">{{ __('billing.invoice.manual_help') }}</p>
            </section>
        @endif
    </div>
</x-layouts.tenant>
