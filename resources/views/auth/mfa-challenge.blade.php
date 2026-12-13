<x-layouts.auth :area="$area" :title="__('auth.mfa.title')">
    <span class="grid size-11 place-items-center rounded-xl bg-brand/10 text-brand"><i data-lucide="smartphone" class="size-5"></i></span>
    <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ __('auth.mfa.title') }}</h1>
    <p class="mt-1 text-sm text-ink-muted">{{ __('auth.mfa.subtitle') }}</p>

    <form method="POST" action="{{ $area->route('mfa.verify') }}" class="mt-6 space-y-5" novalidate>
        @csrf
        <x-ui.input name="code" :label="__('auth.mfa.code')" autocomplete="one-time-code" inputmode="text" maxlength="11" required autofocus class="[&_input]:tracking-[0.3em]" />
        <button type="submit" class="btn-primary w-full">{{ __('auth.mfa.submit') }}</button>
    </form>
    <p class="mt-6 text-center text-sm">
        <a href="{{ $area->route('login') }}" class="font-medium text-brand hover:underline">{{ __('auth.mfa.back') }}</a>
    </p>
</x-layouts.auth>
