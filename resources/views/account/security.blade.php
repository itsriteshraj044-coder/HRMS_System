<x-dynamic-component :component="$layout" :title="__('account.security.title')">
    <x-ui.page-header :title="__('account.security.title')" :subtitle="__('account.security.subtitle')" />

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Password --}}
        <section class="card p-6" aria-labelledby="pw-h">
            <h2 id="pw-h" class="font-semibold">{{ __('account.password.title') }}</h2>
            <p class="mt-1 text-sm text-ink-muted">
                {{ $account->password_changed_at ? __('account.password.last_changed', ['when' => $account->password_changed_at->diffForHumans()]) : __('account.password.never_changed') }}
            </p>
            <form method="POST" action="{{ $area->route('account.password') }}" class="mt-5 space-y-4" novalidate>
                @csrf @method('PUT')
                <x-ui.input name="current_password" type="password" :label="__('account.password.current')" autocomplete="current-password" required />
                <x-ui.input name="password" type="password" id="new-password" :label="__('account.password.new')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" type="password" :label="__('account.password.confirm')" autocomplete="new-password" required />
                <button type="submit" class="btn-primary">{{ __('account.password.submit') }}</button>
            </form>
        </section>
    </div>

    {{-- Devices --}}
    <section class="card p-6" aria-labelledby="sessions-h">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 id="sessions-h" class="font-semibold">{{ __('account.sessions.title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('account.sessions.description') }}</p>
            </div>
            @if ($sessions->count() > 1)
                <form method="POST" action="{{ $area->route('account.sessions.others') }}" class="flex flex-wrap items-end gap-2" x-data="{ open: false }">
                    @csrf @method('DELETE')
                    <div x-show="open" x-cloak class="w-56">
                        <x-ui.input name="password" type="password" id="others-password" :label="__('account.password.current')" autocomplete="current-password" />
                    </div>
                    <button type="button" class="btn-secondary" x-show="!open" x-on:click="open = true">{{ __('account.sessions.revoke_others') }}</button>
                    <button type="submit" class="btn-primary" x-show="open" x-cloak>{{ __('account.sessions.revoke_others') }}</button>
                </form>
            @endif
        </div>

        @if (! $sessionsSupported)
            <p class="mt-4 text-sm text-ink-subtle">{{ __('account.sessions.unsupported') }}</p>
        @else
            <ul class="mt-5 divide-y divide-line">
                @foreach ($sessions as $s)
                    <li class="flex items-center gap-4 py-3">
                        <span class="grid size-9 place-items-center rounded-lg bg-surface-sunken text-ink-muted"><i data-lucide="monitor" class="size-4"></i></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ \Illuminate\Support\Str::limit($s->user_agent ?: __('account.sessions.unknown_device'), 80) }}</p>
                            <p class="text-xs text-ink-subtle">{{ $s->ip_address }} · {{ __('account.sessions.last_active', ['when' => $s->last_active->diffForHumans()]) }}</p>
                        </div>
                        @if ($s->is_current)
                            <span class="badge bg-brand/10 text-brand">{{ __('account.sessions.this_device') }}</span>
                        @else
                            <form method="POST" action="{{ $area->route('account.sessions.destroy', ['session' => $s->id]) }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-secondary px-3 py-1.5 text-xs">{{ __('account.sessions.revoke') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- History --}}
    <section class="card p-6" aria-labelledby="history-h">
        <h2 id="history-h" class="font-semibold">{{ __('account.history.title') }}</h2>
        @if ($history->isEmpty())
            <p class="mt-4 text-sm text-ink-subtle">{{ __('account.history.empty') }}</p>
        @else
            <ul class="mt-4 divide-y divide-line">
                @foreach ($history as $event)
                    @php $bad = in_array($event->event, ['login_failed', 'account_locked', 'new_device'], true); @endphp
                    <li class="flex items-center gap-3 py-2.5 text-sm">
                        <i data-lucide="{{ $bad ? 'circle-alert' : 'history' }}" class="size-4 {{ $bad ? 'text-warning' : 'text-ink-subtle' }}"></i>
                        <span class="flex-1">{{ __('account.history.events.'.$event->event) }}</span>
                        <span class="hidden text-xs text-ink-subtle sm:inline">{{ $event->ip_address }}</span>
                        <time class="text-xs text-ink-subtle" datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->diffForHumans() }}</time>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-dynamic-component>
