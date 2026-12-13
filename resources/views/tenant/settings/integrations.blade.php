@php $i = fn ($k, $p = []) => __('integrations.'.$k, $p); @endphp
<x-layouts.tenant :title="$i('title')">
    <x-ui.page-header :title="$i('title')" :subtitle="$i('subtitle')" />
    @if (session('error'))<p class="card border-danger/40 bg-danger/5 p-4 text-sm text-danger" role="alert">{{ session('error') }}</p>@endif

    <section class="space-y-4" aria-labelledby="ch-h">
        <h2 id="ch-h" class="text-lg font-semibold">{{ $i('channels') }}</h2>
        <p class="text-sm text-ink-muted">{{ $i('channels_help') }}</p>
        <div class="grid gap-6 lg:grid-cols-3">
            @foreach (\App\Services\Notifications\MessagingChannels::CHANNELS as $ch)
                @php $cfg = $settings['channels'][$ch]; @endphp
                <form method="POST" action="{{ route('tenant.settings.integrations.channel', $ch) }}" class="card space-y-3 p-6" novalidate
                      x-data="{ provider: @js($cfg['provider'] ?? \App\Services\Notifications\MessagingChannels::PROVIDERS[$ch][0]) }">@csrf @method('PUT')
                    <div class="flex items-center justify-between">
                        <h3 class="font-semibold">{{ $i('channel_names.'.$ch) }}</h3>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked($cfg['enabled']) class="accent-[var(--brand-primary)]"> {{ $i('enabled') }}</label>
                    </div>
                    <div>
                        <label for="p-{{ $ch }}" class="label">{{ $i('provider') }}</label>
                        <select id="p-{{ $ch }}" name="provider" x-model="provider" class="field">
                            @foreach (\App\Services\Notifications\MessagingChannels::PROVIDERS[$ch] as $p)<option value="{{ $p }}">{{ $i('providers.'.$p) }}</option>@endforeach
                        </select>
                    </div>
                    @foreach (\App\Services\Notifications\MessagingChannels::PROVIDERS[$ch] as $p)
                        <div x-show="provider === '{{ $p }}'" x-cloak class="space-y-3">
                            @foreach (\App\Services\Notifications\MessagingChannels::FIELDS[$p] as $f)
                                @php $secretField = in_array($f, \App\Services\Notifications\MessagingChannels::SECRET_FIELDS, true); $stored = $cfg['provider'] === $p ? ($cfg['config'][$f] ?? '') : ''; @endphp
                                <div>
                                    <label for="{{ $ch }}-{{ $p }}-{{ $f }}" class="label">{{ $i('fields.'.$f) }}</label>
                                    @if ($f === 'service_account_json')
                                        <textarea id="{{ $ch }}-{{ $p }}-{{ $f }}" name="config[{{ $f }}]" rows="4" class="field font-mono text-xs" x-bind:disabled="provider !== '{{ $p }}'" placeholder="{{ $stored ? $i('stored_secret') : '{ "type": "service_account", … }' }}"></textarea>
                                    @else
                                        <input id="{{ $ch }}-{{ $p }}-{{ $f }}" name="config[{{ $f }}]" type="{{ $secretField ? 'password' : 'text' }}" autocomplete="off" class="field" x-bind:disabled="provider !== '{{ $p }}'"
                                               value="{{ $secretField ? '' : $stored }}" placeholder="{{ $secretField && $stored ? $i('stored_secret') : '' }}">
                                    @endif
                                    @error('config.'.$f)<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                            <p class="text-xs text-ink-subtle">{{ $i('provider_help.'.$p) }}</p>
                        </div>
                    @endforeach
                    <div class="flex flex-wrap gap-2">
                        <button class="btn-primary">{{ __('common.save') }}</button>
                        @if ($cfg['enabled'])<button formaction="{{ route('tenant.settings.integrations.test', $ch) }}" formmethod="POST" name="_method" value="POST" class="btn-secondary">{{ $i('test') }}</button>@endif
                    </div>
                </form>
            @endforeach
        </div>
        <form method="POST" action="{{ route('tenant.settings.integrations.limit') }}" class="card flex flex-wrap items-end gap-3 p-4" novalidate>@csrf @method('PUT')
            <div class="w-48"><x-ui.input name="daily_limit" type="number" min="0" :label="$i('daily_limit')" :value="$settings['daily_limit']" /></div>
            <button class="btn-secondary">{{ __('common.save') }}</button>
            <p class="text-xs text-ink-subtle">{{ $i('daily_limit_help', ['count' => $sentToday]) }}</p>
        </form>
        <details class="card p-4">
            <summary class="cursor-pointer text-sm font-medium">{{ $i('delivery_log') }}</summary>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr><th class="px-3 py-2 text-start">{{ $i('when') }}</th><th class="px-3 py-2 text-start">{{ $i('member') }}</th><th class="px-3 py-2 text-start">{{ $i('channel') }}</th><th class="px-3 py-2 text-start">{{ $i('status') }}</th><th class="px-3 py-2 text-start">{{ $i('detail') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($deliveries as $d)
                            <tr><td class="px-3 py-2">{{ $d->created_at?->diffForHumans() }}</td><td class="px-3 py-2">{{ $d->user?->name }}</td><td class="px-3 py-2">{{ $i('channel_names.'.$d->channel) }} · {{ $d->provider }}</td>
                                <td class="px-3 py-2">{{ $i('statuses.'.$d->status) }}</td><td class="px-3 py-2 text-xs text-ink-subtle">{{ $d->recipient }} {{ $d->error }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-6 text-center text-ink-subtle">{{ $i('no_deliveries') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    <section class="space-y-4" aria-labelledby="wh-h">
        <h2 id="wh-h" class="text-lg font-semibold">{{ $i('webhooks.title') }}</h2>
        <p class="text-sm text-ink-muted">{{ $i('webhooks.help') }}</p>
        @if ($secret)
            <div class="card border-warning/40 bg-warning/5 p-4 text-sm" role="status">
                <p class="font-medium">{{ $i('webhooks.secret_once') }}</p>
                <code class="mt-2 block select-all break-all rounded bg-surface-sunken p-2 text-xs">{{ $secret }}</code>
            </div>
        @endif
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                @forelse ($webhooks as $w)
                    <details class="card p-4">
                        <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2">
                            <span><span class="font-medium {{ $w->is_active ? '' : 'text-ink-subtle line-through' }}">{{ $w->name }}</span>
                                <span class="block text-xs text-ink-subtle">{{ $w->url }}</span></span>
                            <span class="text-xs text-ink-muted">{{ $w->is_active ? $i('webhooks.active') : $i('webhooks.paused') }} · {{ $i('webhooks.failures', ['count' => $w->failure_count]) }}</span>
                        </summary>
                        <form method="POST" action="{{ route('tenant.settings.webhooks.update', $w->id) }}" class="mt-4 space-y-3" novalidate>@csrf @method('PUT')
                            @include('tenant.settings.partials.webhook-fields', ['hook' => $w])
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($w->is_active) class="accent-[var(--brand-primary)]"> {{ $i('webhooks.active') }}</label>
                            <div class="flex flex-wrap gap-2">
                                <button class="btn-primary">{{ __('common.save') }}</button>
                                <button formaction="{{ route('tenant.settings.webhooks.test', $w->id) }}" name="_method" value="POST" class="btn-secondary">{{ $i('webhooks.test') }}</button>
                                <button formaction="{{ route('tenant.settings.webhooks.destroy', $w->id) }}" name="_method" value="DELETE" class="btn-secondary text-danger">{{ $i('webhooks.delete') }}</button>
                            </div>
                        </form>
                    </details>
                @empty
                    <p class="card p-8 text-center text-sm text-ink-subtle">{{ $i('webhooks.none') }}</p>
                @endforelse
                <details class="card p-4">
                    <summary class="cursor-pointer text-sm font-medium">{{ $i('webhooks.recent') }}</summary>
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @forelse ($webhookDeliveries as $d)
                            <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ $d->webhook?->name }} · <code class="text-xs">{{ $d->event }}</code></span>
                                <span class="text-xs text-ink-muted">{{ $i('webhooks.delivery_statuses.'.$d->status) }} · {{ $d->response_status ?? $d->error ?? '—' }} · {{ $i('webhooks.attempts', ['count' => $d->attempts]) }}</span></li>
                        @empty
                            <li class="py-2 text-ink-subtle">{{ $i('no_deliveries') }}</li>
                        @endforelse
                    </ul>
                </details>
            </div>
            <section class="card h-fit p-6">
                <h3 class="font-semibold">{{ $i('webhooks.new') }}</h3>
                <form method="POST" action="{{ route('tenant.settings.webhooks.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.settings.partials.webhook-fields', ['hook' => null])
                    <button class="btn-primary w-full">{{ $i('webhooks.new') }}</button>
                </form>
                <p class="mt-3 text-xs text-ink-subtle">{{ $i('webhooks.signature_help') }}</p>
            </section>
        </div>
    </section>
</x-layouts.tenant>
