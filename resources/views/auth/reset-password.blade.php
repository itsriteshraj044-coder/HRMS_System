<x-layouts.auth :area="$area" :title="__('auth.reset.title')">
    <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.reset.title') }}</h1>

    <form method="POST" action="{{ $area->route('password.update') }}" class="mt-6 space-y-5" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.input name="email" type="email" :label="__('auth.login.email')" :value="$email" autocomplete="username" required />
        <x-ui.input name="password" type="password" :label="__('auth.reset.password')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
        <x-ui.input name="password_confirmation" type="password" :label="__('auth.reset.password_confirmation')" autocomplete="new-password" required />
        <button type="submit" class="btn-primary w-full">{{ __('auth.reset.submit') }}</button>
    </form>
</x-layouts.auth>
