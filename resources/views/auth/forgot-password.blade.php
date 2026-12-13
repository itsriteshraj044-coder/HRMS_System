<x-layouts.auth :area="$area" :title="__('auth.forgot.title')">
    <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.forgot.title') }}</h1>
    <p class="mt-1 text-sm text-ink-muted">{{ __('auth.forgot.subtitle') }}</p>

    <div class="mt-6"><x-ui.flash /></div>

    <form method="POST" action="{{ $area->route('password.email') }}" class="mt-6 space-y-5" novalidate>
        @csrf
        <x-ui.input name="email" type="email" :label="__('auth.login.email')" autocomplete="email" required autofocus />
        <button type="submit" class="btn-primary w-full">{{ __('auth.forgot.submit') }}</button>
    </form>
    <p class="mt-6 text-center text-sm">
        <a href="{{ $area->route('login') }}" class="font-medium text-brand hover:underline">{{ __('auth.forgot.back') }}</a>
    </p>
</x-layouts.auth>
