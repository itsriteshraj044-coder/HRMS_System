<x-dynamic-component :component="$layout" :title="__('account.mfa.setup_title')">
    <x-ui.page-header :title="__('account.mfa.setup_title')" :subtitle="__('account.mfa.description')" />

    <section class="card max-w-2xl p-6">
        <p class="text-sm">{{ __('account.mfa.step_scan') }}</p>
        <div class="mt-4 flex flex-col items-start gap-6 sm:flex-row">
            <div class="rounded-xl border border-line bg-white p-3 [&_svg]:size-44" role="img" aria-label="QR code">
                {!! $qr !!}
            </div>
            <div class="min-w-0">
                <p class="text-sm text-ink-muted">{{ __('account.mfa.step_manual') }}</p>
                <code class="mt-2 block break-all rounded-lg bg-surface-sunken px-3 py-2 font-mono text-sm tracking-wider select-all">{{ $secret }}</code>
            </div>
        </div>

        <form method="POST" action="{{ $area->route('account.mfa.store') }}" class="mt-8 max-w-xs space-y-4" novalidate>
            @csrf
            <p class="text-sm">{{ __('account.mfa.step_verify') }}</p>
            <x-ui.input name="code" :label="__('account.mfa.code')" autocomplete="one-time-code" inputmode="numeric" maxlength="6" required autofocus />
            <button type="submit" class="btn-primary">{{ __('account.mfa.confirm') }}</button>
        </form>
    </section>
</x-dynamic-component>
