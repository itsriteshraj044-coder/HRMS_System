<x-layouts.base :title="__('platform.landing.title')">
    <main class="mx-auto flex min-h-full max-w-5xl flex-col px-4 py-12 sm:px-6 sm:py-20">
        <header class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-brand text-brand-contrast">
                <i data-lucide="users-round" class="size-5"></i>
            </span>
            <span class="text-lg font-semibold tracking-tight">{{ config('hrms.product_name') }}</span>
        </header>

        <section class="mt-14 max-w-3xl">
            <h1 class="text-3xl font-semibold tracking-tight text-balance sm:text-5xl">{{ __('platform.landing.title') }}</h1>
            <p class="mt-5 text-base text-ink-muted sm:text-lg">{{ __('platform.landing.subtitle') }}</p>
            <p class="mt-6 text-sm text-ink-subtle">
                {{ __('platform.landing.workspace_hint', ['example' => url(config('hrms.tenant_path_prefix').'/your-company')]) }}
            </p>
        </section>

        <section class="mt-14 grid gap-4 sm:grid-cols-2">
            @foreach (['isolation' => 'shield-check', 'branding' => 'palette', 'modules' => 'blocks', 'hosting' => 'server'] as $key => $icon)
                <article class="card p-6">
                    <i data-lucide="{{ $icon }}" class="size-5 text-brand"></i>
                    <h2 class="mt-3 font-semibold">{{ __("platform.landing.pillars.$key.title") }}</h2>
                    <p class="mt-1.5 text-sm text-ink-muted">{{ __("platform.landing.pillars.$key.body") }}</p>
                </article>
            @endforeach
        </section>
    </main>
</x-layouts.base>
