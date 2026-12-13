<x-layouts.auth :area="$area" :title="__('auth.invitation.title', ['company' => $area->tenant->name])">
    <h1 class="text-2xl font-semibold tracking-tight">{{ __('auth.invitation.title', ['company' => $area->tenant->name]) }}</h1>

    @if ($user->hasChosenPassword())
        <p class="mt-2 text-sm text-ink-muted">{{ __('auth.invitation.existing', ['email' => $user->email]) }}</p>
    @else
        <p class="mt-2 text-sm text-ink-muted">{{ __('auth.invitation.subtitle', ['company' => $area->tenant->name]) }}</p>
    @endif

    <form method="POST" action="{{ $area->route('invitation.accept', ['token' => $token]) }}" class="mt-6 space-y-5" novalidate>
        @csrf
        <div class="space-y-1.5">
            <p class="text-sm font-medium">{{ __('auth.invitation.email') }}</p>
            <p class="rounded-lg bg-surface-sunken px-3 py-2.5 text-sm text-ink-muted">{{ $user->email }}</p>
        </div>
        @if ($user->hasChosenPassword())
            <x-ui.input name="current_password" type="password" :label="__('auth.invitation.current_password')" autocomplete="current-password" required autofocus />
        @else
            <x-ui.input name="name" :label="__('auth.invitation.name')" :value="$user->name" autocomplete="name" required autofocus />
            <x-ui.input name="password" type="password" :label="__('auth.invitation.password')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
            <x-ui.input name="password_confirmation" type="password" :label="__('auth.invitation.password_confirmation')" autocomplete="new-password" required />
        @endif
        <button type="submit" class="btn-primary w-full">{{ __('auth.invitation.submit') }}</button>
    </form>
</x-layouts.auth>
