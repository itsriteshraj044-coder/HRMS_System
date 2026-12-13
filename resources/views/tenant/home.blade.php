<x-layouts.base :title="$branding?->product_name ?? $tenant->name" :branding="$branding" :product-name="$branding?->product_name ?? $tenant->name">
    <main class="grid min-h-full lg:grid-cols-2">
        <section class="relative hidden overflow-hidden bg-sidebar text-sidebar-contrast lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div class="pointer-events-none absolute -end-24 -top-24 size-96 rounded-full bg-brand opacity-30 blur-3xl"></div>
            <div class="relative flex items-center gap-3">
                <span class="grid size-11 place-items-center rounded-xl bg-brand text-lg font-semibold text-brand-contrast" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}
                </span>
                <span class="text-lg font-semibold">{{ $branding?->product_name ?? $tenant->name }}</span>
            </div>
            <div class="relative max-w-md">
                <p class="text-3xl font-semibold leading-tight text-balance">{{ $branding?->login_heading ?? $tenant->name }}</p>
                @if ($branding?->welcome_message)
                    <p class="mt-4 opacity-80">{{ $branding->welcome_message }}</p>
                @endif
            </div>
            <p class="relative text-sm opacity-60">{{ $branding?->copyright_text ?? '© '.now()->year.' '.$tenant->name }}</p>
        </section>

        <section class="flex flex-col justify-center px-4 py-12 sm:px-12">
            <div class="mx-auto w-full max-w-sm">
                <p class="text-sm font-medium text-brand">{{ __('tenancy.home.workspace') }}</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight" data-testid="tenant-name">{{ $tenant->name }}</h1>
                @if ($branding?->welcome_message)
                    <p class="mt-3 text-sm text-ink-muted lg:hidden">{{ $branding->welcome_message }}</p>
                @endif

                <a href="{{ route('tenant.login', ['tenant' => $tenant->slug]) }}" class="btn-primary mt-8 w-full">{{ __('auth.login.submit') }}</a>

                @if ($branding?->support_email || $branding?->support_phone)
                    <p class="mt-10 text-sm text-ink-subtle">
                        {{ __('tenancy.home.support', ['contact' => $branding->support_email ?? $branding->support_phone]) }}
                    </p>
                @endif
                @if ($branding?->show_powered_by ?? true)
                    <p class="mt-4 text-xs text-ink-subtle">{{ __('tenancy.home.powered_by', ['product' => config('hrms.product_name')]) }}</p>
                @endif
            </div>
        </section>
    </main>
</x-layouts.base>
