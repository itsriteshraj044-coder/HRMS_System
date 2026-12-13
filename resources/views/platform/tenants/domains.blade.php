<x-layouts.platform :title="__('domains.title')">
    @include('platform.tenants._tabs')
    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">
            <h2 class="font-semibold">{{ __('domains.title') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ __('domains.subtitle') }}</p>
            <p class="mt-4 text-sm"><span class="text-ink-subtle">{{ __('domains.path_address') }}:</span> <code>{{ $pathUrl }}</code></p>

            <ul class="mt-6 space-y-4">
                @forelse ($domains as $d)
                    <li class="rounded-xl border border-line p-4" x-data="{ open: false }">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ $d->domain }}</span>
                            <span class="badge bg-surface-sunken text-ink-muted">{{ __('domains.types.'.$d->type) }}</span>
                            <span class="badge {{ $d->status === 'active' ? 'bg-success/10 text-success' : ($d->status === 'failed' ? 'bg-danger/10 text-danger' : 'bg-info/10 text-info') }}">{{ __('domains.statuses.'.$d->status) }}</span>
                            @if ($d->is_primary)<span class="badge bg-brand/10 text-brand">{{ __('domains.primary') }}</span>@endif
                            <span class="text-xs text-ink-subtle">{{ __('domains.ssl') }}: {{ __('domains.ssl_statuses.'.$d->ssl_status) }}</span>
                        </div>
                        @if ($d->last_checked_at)
                            <p class="mt-1 text-xs text-ink-subtle">{{ __('domains.last_checked', ['when' => $d->last_checked_at->diffForHumans()]) }}</p>
                        @endif

                        @if (! $d->verified_at)
                            <div class="mt-3 rounded-lg bg-surface-sunken p-3 text-sm">
                                <p class="font-medium">{{ __('domains.instructions_title') }}</p>
                                <p class="mt-1 text-ink-muted">{{ __('domains.instructions') }}</p>
                                <dl class="mt-2 grid gap-1 sm:grid-cols-[8rem_1fr]">
                                    <dt class="text-ink-subtle">TXT · {{ __('domains.txt_host') }}</dt><dd><code class="break-all select-all">{{ $service->txtHost($d) }}</code></dd>
                                    <dt class="text-ink-subtle">{{ __('domains.txt_value') }}</dt><dd><code class="break-all select-all">{{ $service->txtValue($d) }}</code></dd>
                                </dl>
                            </div>
                        @endif

                        @can('tenants.domains')
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @if (! $d->verified_at)
                                    <form method="POST" action="{{ route('platform.tenants.domains.verify', [$tenant, $d]) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('domains.verify') }}</button></form>
                                @elseif ($d->status !== 'active')
                                    <button type="button" class="btn-primary px-3 py-1.5 text-xs" x-on:click="open = !open">{{ __('domains.activate') }}</button>
                                @endif
                                @if ($d->status === 'active' && ! $d->is_primary)
                                    <form method="POST" action="{{ route('platform.tenants.domains.primary', [$tenant, $d]) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('domains.make_primary') }}</button></form>
                                @endif
                                @if ($d->status === 'active')
                                    <form method="POST" action="{{ route('platform.tenants.domains.disable', [$tenant, $d]) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs text-warning">{{ __('domains.disable') }}</button></form>
                                @endif
                                <form method="POST" action="{{ route('platform.tenants.domains.destroy', [$tenant, $d]) }}">@csrf @method('DELETE')<button class="btn-secondary px-3 py-1.5 text-xs text-danger">{{ __('domains.remove') }}</button></form>
                            </div>
                            @if ($d->verified_at && $d->status !== 'active')
                                <form method="POST" action="{{ route('platform.tenants.domains.activate', [$tenant, $d]) }}" class="mt-3 space-y-2 rounded-lg bg-surface-sunken p-3" x-show="open" x-cloak>
                                    @csrf
                                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ssl_confirmed" value="1" class="mt-0.5 size-4 accent-[var(--brand-primary)]"> {{ __('domains.ssl_confirmed') }}</label>
                                    <button class="btn-primary px-3 py-1.5 text-xs">{{ __('domains.activate') }}</button>
                                </form>
                            @endif
                        @endcan
                    </li>
                @empty
                    <li class="text-sm text-ink-subtle">{{ __('domains.empty') }}</li>
                @endforelse
            </ul>
        </section>

        <div class="space-y-6">
            @can('tenants.domains')
                <section class="card p-6">
                    <h2 class="font-semibold">{{ __('domains.add') }}</h2>
                    <form method="POST" action="{{ route('platform.tenants.domains.store', $tenant) }}" class="mt-4 space-y-3">
                        @csrf
                        <label for="type" class="block text-sm font-medium">{{ __('domains.type') }}</label>
                        <select id="type" name="type" class="field">
                            <option value="custom">{{ __('domains.types.custom') }}</option>
                            @if ($subdomainBase)<option value="subdomain">{{ __('domains.types.subdomain') }} (*.{{ $subdomainBase }})</option>@endif
                        </select>
                        <x-ui.input name="domain" :label="__('domains.domain')" placeholder="hr.client.com" required />
                        <button class="btn-primary">{{ __('domains.add') }}</button>
                    </form>
                </section>
            @endcan
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('domains.setup_title') }}</h2>
                <ol class="mt-3 list-decimal space-y-2 ps-5 text-sm text-ink-muted">
                    @foreach (__('domains.setup_steps') as $s)<li>{{ $s }}</li>@endforeach
                </ol>
            </section>
        </div>
    </div>
</x-layouts.platform>
