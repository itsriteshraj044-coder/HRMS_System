<x-layouts.auth :area="$area" :title="__('auth.login.title')">
    <h1 class="text-2xl font-semibold tracking-tight">
        {{ $area->isTenant() ? __('auth.login.tenant_heading', ['company' => $area->tenant->name]) : __('auth.login.platform_heading') }}
    </h1>
    @if ($area->isPlatform())
        <p class="mt-1 text-sm text-ink-muted">{{ __('auth.login.platform_subtitle') }}</p>
    @endif

    <div class="mt-6"><x-ui.flash /></div>

    <form method="POST" action="{{ $area->route('login.store') }}" class="mt-6 space-y-5" novalidate>
        @csrf
        <x-ui.input name="email" type="email" :label="__('auth.login.email')" autocomplete="username" required autofocus />
        <div class="space-y-1.5">
            <x-ui.input name="password" type="password" :label="__('auth.login.password')" autocomplete="current-password" required />
            <div class="text-end">
                <a href="{{ $area->route('password.request') }}" class="text-sm font-medium text-brand hover:underline">{{ __('auth.login.forgot') }}</a>
            </div>
        </div>
        <button type="submit" class="btn-primary w-full">{{ __('auth.login.submit') }}</button>
    </form>
</x-layouts.auth>
