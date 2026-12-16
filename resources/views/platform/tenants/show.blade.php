<x-layouts.platform :title="$tenant->name">
    @include('platform.tenants._tabs')
    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">
            <dl class="grid gap-5 sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.address') }}</dt>
                    <dd class="mt-1 text-sm"><a class="text-brand hover:underline" href="{{ url(config('hrms.tenant_path_prefix').'/'.$tenant->slug) }}" target="_blank" rel="noopener">{{ url(config('hrms.tenant_path_prefix').'/'.$tenant->slug) }}</a></dd>
                    @foreach ($tenant->domains->where('status', 'active') as $d)
                        <dd class="text-sm text-ink-muted">https://{{ $d->domain }} @if ($d->is_primary)<span class="badge bg-brand/10 text-brand">{{ __('domains.primary') }}</span>@endif</dd>
                    @endforeach
                </div>
                <div>
                    <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.owner') }}</dt>
                    <dd class="mt-1 text-sm">
                        @if ($owner)
                            {{ $owner->user->name }} <span class="text-ink-subtle">· {{ $owner->user->email }}</span>
                            @if ($owner->status === 'invited')<span class="badge ms-1 bg-info/10 text-info">{{ __('tenants.overview.owner_pending') }}</span>@endif
                        @else — @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.industry') }}</dt>
                    <dd class="mt-1 text-sm">{{ $tenant->industry?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.regional') }}</dt>
                    <dd class="mt-1 text-sm">{{ $tenant->country_code ?? '—' }} · {{ $tenant->timezone }} · {{ $tenant->currency }} · {{ strtoupper($tenant->locale) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.limits') }}</dt>
                    <dd class="mt-1 text-sm">
                        @if ($tenant->max_employees || $tenant->max_admins || $tenant->max_branches || $tenant->storage_limit_mb)
                            {{ __('onboarding.license.max_employees') }}: {{ $tenant->max_employees ?? '—' }} ·
                            {{ __('onboarding.license.max_admins') }}: {{ $tenant->max_admins ?? '—' }} ·
                            {{ __('onboarding.license.max_branches') }}: {{ $tenant->max_branches ?? '—' }} ·
                            {{ __('onboarding.license.storage_limit_mb') }}: {{ $tenant->storage_limit_mb ?? '—' }}
                        @else
                            <span class="text-ink-subtle">{{ __('tenants.overview.unlimited') }}</span>
                        @endif
                    </dd>
                </div>
                @if ($tenant->trial_ends_at)
                    <div>
                        <dt class="text-xs text-ink-subtle">{{ __('tenants.overview.trial_ends') }}</dt>
                        <dd class="mt-1 text-sm">{{ $tenant->trial_ends_at->toFormattedDateString() }} ({{ $tenant->trial_ends_at->diffForHumans() }})</dd>
                    </div>
                @endif
                @if ($tenant->suspension_reason)
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-ink-subtle">{{ __('tenants.actions.suspend_reason') }}</dt>
                        <dd class="mt-1 text-sm text-warning">{{ $tenant->suspension_reason }}</dd>
                    </div>
                @endif
            </dl>

            <h2 class="mt-8 text-sm font-medium text-ink-muted">{{ __('tenants.overview.modules') }}</h2>
            <ul class="mt-2 flex flex-wrap gap-1.5">
                @foreach ($enabledModules as $m)
                    <li class="badge {{ $m->is_available ? 'bg-brand/10 text-brand' : 'bg-surface-sunken text-ink-muted' }}">{{ $m->name }}</li>
                @endforeach
            </ul>
        </section>

        {{-- Actions --}}
        <section class="card space-y-5 p-6" x-data="{ open: null }">
            <h2 class="font-semibold">{{ __('tenants.actions.title') }}</h2>
            @php $status = $tenant->status->value; @endphp

            @can('tenants.suspend')
                @if (in_array($status, ['active', 'trial', 'expired', 'pending'], true))
                    <div>
                        <button type="button" class="btn-secondary w-full text-warning" x-on:click="open = open === 'suspend' ? null : 'suspend'">{{ __('tenants.actions.suspend') }}</button>
                        <form method="POST" action="{{ route('platform.tenants.suspend', $tenant) }}" class="mt-3 space-y-3" x-show="open === 'suspend'" x-cloak>
                            @csrf
                            <x-ui.input name="reason" :label="__('tenants.actions.suspend_reason')" required />
                            <button class="btn-primary w-full">{{ __('tenants.actions.suspend') }}</button>
                        </form>
                    </div>
                @endif
                @if (in_array($status, ['suspended', 'pending'], true))
                    <form method="POST" action="{{ route('platform.tenants.reactivate', $tenant) }}">@csrf
                        <button class="btn-primary w-full">{{ __('tenants.actions.reactivate') }}</button>
                    </form>
                @endif
            @endcan

            @can('tenants.export')
                <a href="{{ route('platform.tenants.export', $tenant) }}" class="btn-secondary w-full"><i data-lucide="download" class="size-4"></i>{{ __('tenants.actions.export') }}</a>
            @endcan

            @if ($owner)
                @can('tenants.invitations')
                    <div>
                        <button type="button" class="btn-secondary w-full" x-on:click="open = open === 'owner-password' ? null : 'owner-password'"><i data-lucide="key-round" class="size-4"></i>{{ __('tenants.actions.reset_owner_password') }}</button>
                        <form method="POST" action="{{ route('platform.tenants.owner-password', $tenant) }}" class="mt-3 space-y-3" x-show="open === 'owner-password'" x-cloak novalidate>
                            @csrf @method('PUT')
                            <p class="text-xs text-ink-subtle">{{ __('tenants.owner_password_help', ['email' => $owner->user->email]) }}</p>
                            <x-ui.input name="password" type="password" id="owner-new-password" :label="__('users.temp_password')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
                            <x-ui.input name="password_confirmation" type="password" id="owner-new-password-confirm" :label="__('users.temp_password_confirm')" autocomplete="new-password" required />
                            <button class="btn-primary w-full">{{ __('tenants.actions.reset_owner_password') }}</button>
                        </form>
                    </div>
                @endcan
            @endif

            @can('tenants.ownership')
                @php $candidates = $members->where('status', 'active')->where('is_owner', false); @endphp
                @if ($candidates->isNotEmpty())
                    <div>
                        <button type="button" class="btn-secondary w-full" x-on:click="open = open === 'owner' ? null : 'owner'">{{ __('tenants.actions.transfer') }}</button>
                        <form method="POST" action="{{ route('platform.tenants.ownership', $tenant) }}" class="mt-3 space-y-3" x-show="open === 'owner'" x-cloak>
                            @csrf
                            <label for="membership_id" class="block text-sm font-medium">{{ __('tenants.actions.transfer_to') }}</label>
                            <select id="membership_id" name="membership_id" class="field" required>
                                @foreach ($candidates as $c)
                                    <option value="{{ $c->id }}">{{ $c->user->name }} ({{ $c->user->email }})</option>
                                @endforeach
                            </select>
                            <button class="btn-primary w-full">{{ __('tenants.actions.transfer') }}</button>
                        </form>
                    </div>
                @endif
            @endcan

            @can('tenants.archive')
                @if ($status !== 'archived')
                    <div>
                        <button type="button" class="btn-secondary w-full text-danger" x-on:click="open = open === 'archive' ? null : 'archive'">{{ __('tenants.actions.archive') }}</button>
                        <form method="POST" action="{{ route('platform.tenants.archive', $tenant) }}" class="mt-3 space-y-3" x-show="open === 'archive'" x-cloak>
                            @csrf
                            <p class="text-xs text-ink-muted">{{ __('tenants.actions.archive_help') }}</p>
                            <x-ui.input name="confirm_slug" id="archive-slug" :label="__('tenants.actions.confirm_slug', ['slug' => $tenant->slug])" autocomplete="off" required />
                            <button class="btn-primary w-full bg-danger">{{ __('tenants.actions.archive') }}</button>
                        </form>
                    </div>
                @else
                    <form method="POST" action="{{ route('platform.tenants.restore', $tenant) }}">@csrf
                        <button class="btn-secondary w-full">{{ __('tenants.actions.restore') }}</button>
                    </form>
                @endif
            @endcan

            @can('tenants.delete')
                @if ($status === 'archived')
                    @if ($canDelete)
                        <div>
                            <button type="button" class="btn-secondary w-full text-danger" x-on:click="open = open === 'delete' ? null : 'delete'">{{ __('tenants.actions.delete') }}</button>
                            <form method="POST" action="{{ route('platform.tenants.destroy', $tenant) }}" class="mt-3 space-y-3" x-show="open === 'delete'" x-cloak>
                                @csrf @method('DELETE')
                                <p class="text-xs text-danger">{{ __('tenants.actions.delete_help', ['days' => $retentionDays]) }}</p>
                                <x-ui.input name="confirm_slug" id="delete-slug" :label="__('tenants.actions.confirm_slug', ['slug' => $tenant->slug])" autocomplete="off" required />
                                <x-ui.input name="password" type="password" :label="__('tenants.actions.password')" autocomplete="current-password" required />
                                <button class="btn-primary w-full bg-danger">{{ __('tenants.actions.delete') }}</button>
                            </form>
                        </div>
                    @else
                        <p class="text-xs text-ink-subtle">{{ __('tenants.actions.delete_unavailable', ['days' => $retentionDays]) }}</p>
                    @endif
                @endif
            @endcan
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('tenants.overview.people') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">
                @foreach (['active', 'invited', 'suspended'] as $s){{ __('users.statuses.'.$s) }}: {{ $memberCounts[$s] ?? 0 }}@if (! $loop->last) · @endif @endforeach
            </p>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($members->take(10) as $m)
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <span class="min-w-0 flex-1 truncate">{{ $m->user->name }} <span class="text-ink-subtle">· {{ $m->user->email }}</span></span>
                        <x-ui.status-badge :status="$m->status" />
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Support access --}}
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('support.title') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('support.platform_help') }}</p>
            @can('support_access.request')
                @if ($myGrant)
                    <p class="mt-4 text-sm text-success">{{ __('support.active_until', ['time' => $myGrant->expires_at->toDayDateTimeString().' UTC']) }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a href="{{ route('platform.tenants.support.show', $tenant) }}" class="btn-primary">{{ __('support.open_view') }}</a>
                        <form method="POST" action="{{ route('platform.tenants.support.revoke', $tenant) }}">@csrf @method('DELETE')<button class="btn-secondary">{{ __('support.revoke') }}</button></form>
                    </div>
                @else
                    <form method="POST" action="{{ route('platform.tenants.support.request', $tenant) }}" class="mt-4 space-y-3">
                        @csrf
                        <x-ui.input name="reason" id="support-reason" :label="__('support.reason')" required />
                        <label for="duration_minutes" class="block text-sm font-medium">{{ __('support.duration') }}</label>
                        <select id="duration_minutes" name="duration_minutes" class="field">
                            @foreach ([15, 30, 60, 120, 240] as $min)<option value="{{ $min }}" @selected($min === 60)>{{ __('support.minutes', ['count' => $min]) }}</option>@endforeach
                        </select>
                        <button class="btn-secondary">{{ __('support.request') }}</button>
                    </form>
                @endif
            @endcan
            <ul class="mt-5 divide-y divide-line">
                @forelse ($grants as $g)
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <span class="min-w-0 flex-1 truncate">{{ $g->platformAdmin?->name }} — <span class="text-ink-muted">{{ $g->reason }}</span></span>
                        <span class="badge bg-surface-sunken text-ink-muted">{{ __('support.statuses.'.$g->displayStatus()) }}</span>
                    </li>
                @empty
                    <li class="py-2 text-sm text-ink-subtle">{{ __('support.none') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('tenants.overview.activity') }}</h2>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($activity as $log)
                <li class="flex items-center gap-3 py-2 text-sm">
                    <code class="flex-1 truncate text-xs">{{ $log->event }}</code>
                    <span class="text-xs text-ink-subtle">{{ __('audit.actors.'.($log->actor_type ?? 'system')) }}</span>
                    <time class="text-xs text-ink-subtle">{{ $log->created_at->diffForHumans() }}</time>
                </li>
            @empty
                <li class="py-2 text-sm text-ink-subtle">{{ __('tenants.overview.no_activity') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.platform>
