@props(['title', 'step' => 1])
<x-layouts.base :title="$title">
    <main id="main" class="mx-auto max-w-2xl space-y-6 px-4 py-10">
        <header>
            <p class="text-sm font-medium text-brand">{{ config('hrms.product_name') }} · {{ __('install.title') }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ $title }}</h1>
            <ol class="mt-4 flex gap-2 text-xs" aria-label="{{ __('install.steps_label') }}">
                @foreach ([1 => __('install.step_requirements'), 2 => __('install.step_database'), 3 => __('install.step_application')] as $n => $label)
                    <li class="rounded-full px-3 py-1 {{ $n === $step ? 'bg-brand text-brand-contrast' : ($n < $step ? 'bg-success/10 text-success' : 'bg-surface-sunken text-ink-muted') }}" @if ($n === $step) aria-current="step" @endif>{{ $n }}. {{ $label }}</li>
                @endforeach
            </ol>
        </header>
        <x-ui.flash />
        {{ $slot }}
    </main>
</x-layouts.base>
