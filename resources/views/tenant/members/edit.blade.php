<x-layouts.tenant :title="__('users.manage_title', ['name' => $membership->user->name])">
    <x-ui.page-header :title="__('users.manage_title', ['name' => $membership->user->name])" :subtitle="$membership->user->email">
        <x-slot:actions>
            <a href="{{ route('tenant.members.index') }}" class="btn-secondary">{{ __('users.actions.back') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex flex-wrap items-center gap-2">
        <x-ui.status-badge :status="$membership->status" />
        @if ($membership->is_owner)<span class="badge bg-brand/10 text-brand">{{ __('users.owner') }}</span>@endif
    </div>

    <form method="POST" action="{{ route('tenant.members.roles', $membership) }}" class="card space-y-5 p-6" novalidate>
        @csrf @method('PUT')
        @if ($membership->is_owner)
            <p class="text-sm text-ink-muted">{{ __('users.owner_note') }}</p>
        @endif
        @include('tenant.members._roles', ['selected' => old('roles', $membership->roles->pluck('id')->all())])
        <button type="submit" class="btn-primary">{{ __('users.actions.save_roles') }}</button>
    </form>

    @if ($canResetPassword)
        @can('users.manage')
            <section class="card p-6" aria-labelledby="pw-reset-h">
                <h2 id="pw-reset-h" class="font-semibold">{{ __('users.reset_password_title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('users.reset_password_help') }}</p>
                <form method="POST" action="{{ route('tenant.members.password', $membership) }}" class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
                    @csrf @method('PUT')
                    <x-ui.input name="password" type="password" id="member-new-password" :label="__('users.temp_password')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
                    <x-ui.input name="password_confirmation" type="password" id="member-new-password-confirm" :label="__('users.temp_password_confirm')" autocomplete="new-password" required />
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary"><i data-lucide="key-round" class="size-4"></i>{{ __('users.actions.reset_password') }}</button></div>
                </form>
            </section>
        @endcan
    @endif

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('users.danger_zone') }}</h2>
        @error('membership') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($membership->status === 'active' && ! $membership->is_owner && $membership->user_id !== auth()->id())
                <form method="POST" action="{{ route('tenant.members.suspend', $membership) }}">@csrf
                    <button class="btn-secondary text-warning">{{ __('users.actions.suspend') }}</button>
                </form>
            @endif
            @if ($membership->status === 'suspended')
                <form method="POST" action="{{ route('tenant.members.reactivate', $membership) }}">@csrf
                    <button class="btn-secondary">{{ __('users.actions.reactivate') }}</button>
                </form>
            @endif
            @can('sessions.manage')
                <form method="POST" action="{{ route('tenant.members.sessions', $membership) }}">@csrf @method('DELETE')
                    <button class="btn-secondary"><i data-lucide="log-out" class="size-4"></i>{{ __('users.actions.revoke_sessions') }}</button>
                </form>
            @endcan
        </div>
    </section>
</x-layouts.tenant>
