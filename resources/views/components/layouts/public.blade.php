@props(['tenant', 'title'])
@php
    $branding = $tenant->branding;
    $productName = $branding?->product_name ?? $tenant->name;
    $logo = \App\Support\Theme\BrandingAssets::url($tenant, $branding, 'logo');
    $favicon = \App\Support\Theme\BrandingAssets::url($tenant, $branding, 'favicon');
@endphp
<x-layouts.base :title="$title" :branding="$branding" :product-name="$productName" :favicon="$favicon">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 btn-secondary">{{ __('nav.skip') }}</a>
    <header class="border-b border-line bg-surface-raised">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4">
            <a href="{{ route('tenant.careers.index') }}" class="flex items-center gap-3">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $tenant->name }}" class="h-9 max-w-48 object-contain">
                @else
                    <span class="grid size-9 place-items-center rounded-lg bg-brand font-semibold text-brand-contrast" aria-hidden="true">{{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}</span>
                    <span class="font-semibold">{{ $tenant->name }}</span>
                @endif
            </a>
            <span class="text-sm text-ink-muted">{{ __('careers.title') }}</span>
        </div>
    </header>
    <main id="main" class="mx-auto max-w-5xl space-y-6 px-4 py-8">
        <x-ui.flash />
        {{ $slot }}
    </main>
    <footer class="mx-auto max-w-5xl px-4 pb-8 text-xs text-ink-subtle">{{ $branding?->footer_text ?? '© '.now()->year.' '.$tenant->name }}</footer>
</x-layouts.base>
