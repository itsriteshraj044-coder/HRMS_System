<x-layouts.platform :title="__('support.view_title', ['company' => $tenant->name])">
    <div role="status" class="flex items-start gap-3 rounded-lg border border-warning/30 bg-warning/5 px-4 py-3 text-sm text-warning">
        <i data-lucide="eye" class="mt-0.5 size-4 shrink-0"></i>
        <p class="flex-1">{{ __('support.view_banner', ['time' => $grant->expires_at->diffForHumans()]) }}</p>
        <form method="POST" action="{{ route('platform.tenants.support.revoke', $tenant) }}">@csrf @method('DELETE')<button class="font-medium underline">{{ __('support.revoke') }}</button></form>
    </div>

    <x-ui.page-header :title="__('support.view_title', ['company' => $tenant->name])" :subtitle="$grant->reason" />

    <section class="card overflow-hidden">
        <h2 class="border-b border-line p-4 font-semibold">{{ __('tenants.overview.people') }}</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <tbody class="divide-y divide-line">
                    @foreach ($members as $m)
                        <tr>
                            <td class="px-4 py-2.5">{{ $m->user->name }} <span class="text-ink-subtle">· {{ $m->user->email }}</span> @if ($m->is_owner)<span class="badge bg-brand/10 text-brand">{{ __('users.owner') }}</span>@endif</td>
                            <td class="px-4 py-2.5 text-ink-muted">{{ $m->roles->pluck('name')->implode(', ') }}</td>
                            <td class="px-4 py-2.5"><x-ui.status-badge :status="$m->status" /></td>
                            <td class="hidden px-4 py-2.5 text-ink-muted md:table-cell">{{ $m->user->mfa_enabled_at ? '2FA ✓' : '—' }}</td>
                            <td class="hidden px-4 py-2.5 text-ink-muted md:table-cell">{{ $m->user->last_login_at?->diffForHumans() ?? __('users.never') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('nav.roles') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($roles as $r)
                    <li class="flex justify-between py-2 text-sm"><span>{{ $r->name }}</span><span class="text-ink-subtle">{{ $r->memberships_count }} · {{ $r->permissions_count }} {{ __('roles.permissions') }}</span></li>
                @endforeach
            </ul>
        </section>
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('tenants.overview.modules') }}</h2>
            <ul class="mt-3 flex flex-wrap gap-1.5">
                @foreach ($modules as $m)<li class="badge bg-surface-sunken text-ink-muted">{{ $m->name }}</li>@endforeach
            </ul>
        </section>
    </div>

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('tenants.overview.activity') }}</h2>
        <ul class="mt-3 divide-y divide-line">
            @foreach ($activity as $log)
                <li class="flex gap-3 py-2 text-sm"><code class="flex-1 truncate text-xs">{{ $log->event }}</code><time class="text-xs text-ink-subtle">{{ $log->created_at->diffForHumans() }}</time></li>
            @endforeach
        </ul>
    </section>
</x-layouts.platform>
