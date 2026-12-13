<x-layouts.tenant :title="__('notifications.title')">
    <x-ui.page-header :title="__('notifications.title')">
        <x-slot:actions>
            <a href="?" class="btn-secondary {{ ! $unreadOnly ? 'border-brand text-brand' : '' }}">{{ __('notifications.all') }}</a>
            <a href="?filter=unread" class="btn-secondary {{ $unreadOnly ? 'border-brand text-brand' : '' }}">{{ __('notifications.unread') }}</a>
            <form method="POST" action="{{ route('tenant.notifications.read-all') }}">@csrf<button class="btn-secondary">{{ __('notifications.mark_all') }}</button></form>
        </x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($items as $n)
                    <li>
                        <a href="{{ route('tenant.notifications.open', $n->id) }}" class="flex items-start gap-3 p-4 hover:bg-surface-sunken">
                            <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-transparent' : 'bg-brand' }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm {{ $n->read_at ? 'text-ink-muted' : 'font-medium' }}">{{ $n->data['title'] ?? '—' }}</span>
                                <span class="block text-xs text-ink-subtle">{{ $n->created_at->diffForHumans() }}</span>
                            </span>
                        </a>
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-ink-subtle">{{ __('notifications.none') }}</li>
                @endforelse
            </ul>
        </div>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('notifications.email_title') }}</h2>
            <form method="POST" action="{{ route('tenant.notifications.preferences') }}" class="mt-3 space-y-2">@csrf @method('PUT')
                @foreach (\App\Support\Notifications\NotificationPreferences::CATEGORIES as $c)
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="email[]" value="{{ $c }}" @checked(! in_array($c, $emailOff, true)) class="mt-1 accent-[var(--brand-primary)]"> {{ __('notifications.categories.'.$c) }}</label>
                @endforeach
                <p class="text-xs text-ink-subtle">{{ __('notifications.email_help') }}</p>
                @php $messaging = app(\App\Services\Notifications\MessagingChannels::class); @endphp
                @foreach ($messaging->enabled() as $ch)
                    @php $on = $messaging->optedIn(auth()->user(), $ch); @endphp
                    <h3 class="pt-3 text-sm font-semibold">{{ __('integrations.channel_names.'.$ch) }}</h3>
                    @foreach (\App\Support\Notifications\NotificationPreferences::CATEGORIES as $c)
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="channels[{{ $ch }}][]" value="{{ $c }}" @checked(in_array($c, $on, true)) class="mt-1 accent-[var(--brand-primary)]"> {{ __('notifications.categories.'.$c) }}</label>
                    @endforeach
                    @if ($ch !== 'push' && ! $messaging->phoneFor(auth()->user()))<p class="text-xs text-warning">{{ __('notifications.no_phone') }}</p>@endif
                    @if ($ch === 'push')<p class="text-xs text-ink-subtle">{{ __('notifications.push_help') }}</p>@endif
                @endforeach
                <button class="btn-secondary w-full">{{ __('notifications.save') }}</button>
            </form>
        </section>
    </div>
    {{ $items->links() }}
</x-layouts.tenant>
