<x-layouts.tenant :title="__('roles.title')">
    <x-ui.page-header :title="__('roles.title')" :subtitle="__('roles.subtitle')">
        @can('roles.manage')
            <x-slot:actions>
                <a href="{{ route('tenant.roles.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('roles.create') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($roles as $role)
            <a href="{{ route('tenant.roles.show', $role) }}" class="card group flex flex-col p-5 transition hover:border-brand/40">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-semibold group-hover:text-brand">{{ $role->name }}</h2>
                    <span class="badge {{ $role->is_system ? 'bg-surface-sunken text-ink-muted' : 'bg-brand/10 text-brand' }}">{{ $role->is_system ? __('roles.system') : __('roles.custom') }}</span>
                </div>
                @if ($role->description)
                    <p class="mt-1.5 line-clamp-2 text-sm text-ink-muted">{{ $role->description }}</p>
                @endif
                <dl class="mt-auto flex gap-6 pt-4 text-sm">
                    <div><dt class="text-xs text-ink-subtle">{{ __('roles.members') }}</dt><dd class="font-semibold tabular-nums">{{ $role->memberships_count }}</dd></div>
                    <div><dt class="text-xs text-ink-subtle">{{ __('roles.permissions') }}</dt><dd class="font-semibold tabular-nums">{{ $role->permissions_count }}</dd></div>
                </dl>
            </a>
        @endforeach
    </div>
</x-layouts.tenant>
