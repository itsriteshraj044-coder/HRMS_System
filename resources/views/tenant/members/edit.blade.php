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

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('users.danger_zone') }}</h2>
        @error('membership') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($membership->status === 'invited')
                @can('users.invite')
                    <form method="POST" action="{{ route('tenant.members.resend', $membership) }}">@csrf
                        <button class="btn-secondary"><i data-lucide="mail" class="size-4"></i>{{ __('users.actions.resend') }}</button>
                    </form>
                @endcan
            @endif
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
