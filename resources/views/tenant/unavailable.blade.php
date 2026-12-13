<x-layouts.base :title="__('tenancy.unavailable.title')">
    <main class="grid min-h-full place-items-center px-4">
        <div class="card max-w-md p-8 text-center">
            <i data-lucide="lock" class="mx-auto size-8 text-ink-subtle"></i>
            <h1 class="mt-4 text-xl font-semibold">{{ __('tenancy.unavailable.title') }}</h1>
            <p class="mt-2 text-sm text-ink-muted">
                @switch($tenant->status->value)
                    @case('suspended') {{ __('tenancy.unavailable.suspended') }} @break
                    @case('pending') {{ __('tenancy.unavailable.pending') }} @break
                    @default {{ __('tenancy.unavailable.generic') }}
                @endswitch
            </p>
        </div>
    </main>
</x-layouts.base>
