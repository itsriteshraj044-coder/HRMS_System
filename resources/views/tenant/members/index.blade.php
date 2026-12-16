<x-layouts.tenant :title="__('users.title')">
    <x-ui.page-header :title="__('users.title')" :subtitle="__('users.subtitle')">
        @can('users.invite')
            <x-slot:actions>
                <a href="{{ route('tenant.members.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('users.add') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <form method="GET" class="flex flex-col gap-2 sm:flex-row" role="search">
        <label for="q" class="sr-only">{{ __('users.search') }}</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('users.search') }}" class="field sm:max-w-xs">
        <label for="status" class="sr-only">{{ __('users.status') }}</label>
        <select id="status" name="status" class="field sm:w-48">
            <option value="">{{ __('users.all_statuses') }}</option>
            @foreach (['active', 'invited', 'suspended'] as $s)
                <option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('users.statuses.'.$s) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('users.filter') }}</button>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-line bg-surface-sunken/60 text-start text-xs uppercase tracking-wide text-ink-subtle">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('users.name') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('users.roles') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('users.status') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('users.password') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('users.last_sign_in') }}</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($memberships as $m)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ $m->user->name }} @if ($m->is_owner)<span class="badge ms-1 bg-brand/10 text-brand">{{ __('users.owner') }}</span>@endif</p>
                                <p class="text-xs text-ink-subtle">{{ $m->user->email }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($m->roles as $role)
                                        <span class="badge bg-surface-sunken text-ink-muted">{{ $role->name }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3"><x-ui.status-badge :status="$m->status" /></td>
                            <td class="hidden px-4 py-3 md:table-cell">
                                @if ($m->user->password_changed_at)
                                    <span class="text-ink-muted">{{ __('users.password_own') }}</span>
                                @else
                                    <span class="badge bg-warning/10 text-warning">{{ __('users.password_temporary') }}</span>
                                @endif
                            </td>
                            <td class="hidden px-4 py-3 text-ink-muted md:table-cell">{{ $m->user->last_login_at?->diffForHumans() ?? __('users.never') }}</td>
                            <td class="px-4 py-3 text-end">
                                @can('users.manage')
                                    <a href="{{ route('tenant.members.edit', $m) }}" class="text-sm font-medium text-brand hover:underline">{{ __('users.actions.edit') }}</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink-subtle">{{ __('users.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $memberships->links() }}
</x-layouts.tenant>
