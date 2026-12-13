@props(['area', 'title'])
@php
    $tenant = $area->tenant;
    $branding = $tenant?->branding;
    $productName = $tenant ? ($branding?->product_name ?? $tenant->name) : config('hrms.product_name');
    $logo = $tenant ? \App\Support\Theme\BrandingAssets::url($tenant, $branding, 'logo') : null;
    $logoDark = $tenant ? (\App\Support\Theme\BrandingAssets::url($tenant, $branding, 'logo_dark') ?? $logo) : null;
    $favicon = $tenant ? \App\Support\Theme\BrandingAssets::url($tenant, $branding, 'favicon') : null;
@endphp
<x-layouts.base :title="$title" :branding="$branding" :product-name="$productName" :favicon="$favicon">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 btn-secondary">{{ __('nav.skip') }}</a>
    <div class="grid min-h-full lg:grid-cols-2">
        @if ($tenant)
            <aside class="relative hidden overflow-hidden bg-sidebar text-sidebar-contrast lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div class="pointer-events-none absolute -end-24 -top-24 size-96 rounded-full bg-brand opacity-30 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -start-16 size-80 rounded-full bg-brand-secondary opacity-20 blur-3xl"></div>
                <div class="relative flex items-center gap-3">
                    @if ($logoDark)
                        <img src="{{ $logoDark }}" alt="{{ $productName }}" class="h-11 max-w-56 object-contain">
                    @else
                        <span class="grid size-11 place-items-center rounded-xl bg-brand text-lg font-semibold text-brand-contrast" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}
                        </span>
                        <span class="text-lg font-semibold">{{ $productName }}</span>
                    @endif
                </div>
                <div class="relative max-w-md">
                    <p class="text-3xl font-semibold leading-tight text-balance">{{ $branding?->login_heading ?? $tenant->name }}</p>
                    @if ($branding?->welcome_message)
                        <p class="mt-4 opacity-80">{{ $branding->welcome_message }}</p>
                    @endif
                </div>
                <p class="relative text-sm opacity-60">{{ $branding?->copyright_text ?? '© '.now()->year.' '.$tenant->name }}</p>
            </aside>
        @else
            <aside class="relative hidden overflow-hidden bg-[#0B1120] text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div class="pointer-events-none absolute -end-24 -top-24 size-96 rounded-full bg-brand opacity-30 blur-3xl"></div>
                <div class="relative flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-xl bg-brand text-brand-contrast"><i data-lucide="shield-check" class="size-5"></i></span>
                    <span class="text-lg font-semibold">{{ config('hrms.product_name') }}</span>
                </div>
                <p class="relative max-w-md text-3xl font-semibold leading-tight">{{ __('auth.login.platform_heading') }}</p>
                <p class="relative text-sm text-white/60">{{ __('auth.login.platform_subtitle') }}</p>
            </aside>
        @endif

        <main id="main" class="flex flex-col justify-center px-4 py-12 sm:px-12">
            <div class="mx-auto w-full max-w-sm">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="{{ $productName }}" class="h-10 max-w-48 object-contain">
                    @else
                        <span class="grid size-10 place-items-center rounded-xl bg-brand font-semibold text-brand-contrast" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($productName, 0, 1)) }}
                        </span>
                        <span class="font-semibold">{{ $productName }}</span>
                    @endif
                </div>
                {{ $slot }}
                @if ($tenant && ($branding?->support_email || $branding?->support_phone))
                    <p class="mt-10 text-sm text-ink-subtle">{{ __('tenancy.home.support', ['contact' => $branding->support_email ?? $branding->support_phone]) }}</p>
                @endif
                @if ($tenant && ($branding?->show_powered_by ?? true))
                    <p class="mt-4 text-xs text-ink-subtle">{{ __('tenancy.home.powered_by', ['product' => config('hrms.product_name')]) }}</p>
                @endif
            </div>
        </main>
    </div>
</x-layouts.base>
