<x-dynamic-component :component="$layout" :title="__('account.mfa.codes_title')">
    @if ($justEnabled)
        <div role="status" class="flex items-center gap-3 rounded-lg border border-success/20 bg-success/5 px-4 py-3 text-sm text-success">
            <i data-lucide="circle-check" class="size-4"></i>{{ __('account.mfa.enabled_now') }}
        </div>
    @endif

    <section class="card max-w-2xl p-6">
        <h1 class="text-xl font-semibold">{{ __('account.mfa.codes_title') }}</h1>
        <p class="mt-2 text-sm text-ink-muted">{{ __('account.mfa.codes_body') }}</p>
        <ul class="mt-6 grid grid-cols-2 gap-2 rounded-xl bg-surface-sunken p-4 font-mono text-sm sm:grid-cols-4" data-testid="recovery-codes">
            @foreach ($codes as $code)
                <li class="select-all">{{ $code }}</li>
            @endforeach
        </ul>
        <a href="{{ $area->route('account.security') }}" class="btn-primary mt-6">{{ __('account.mfa.codes_done') }}</a>
    </section>
</x-dynamic-component>
