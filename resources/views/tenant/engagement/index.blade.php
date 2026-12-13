<x-layouts.tenant :title="__('engagement.title')">
    <x-ui.page-header :title="__('engagement.title')">
        <x-slot:actions><a href="{{ route('tenant.engagement.suggestions') }}" class="btn-secondary">{{ __('engagement.suggestions') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($me && $colleagues)
                @can('engagement.participate')
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('engagement.give') }}</h2>
                        <form method="POST" action="{{ route('tenant.engagement.recognise') }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                            <x-ui.select name="to_employee_id" :label="__('engagement.colleague')" :options="$colleagues" required />
                            <x-ui.select name="badge" :label="__('engagement.badge')" :options="__('engagement.badges')" value="thank_you" />
                            <div class="sm:col-span-2"><x-ui.textarea name="message" :label="__('engagement.message')" rows="3" required /></div>
                            <div class="sm:col-span-2"><button class="btn-primary"><i data-lucide="award" class="size-4"></i>{{ __('engagement.send') }}</button></div>
                        </form>
                    </section>
                @endcan
            @endif

            <h2 class="font-semibold">{{ __('engagement.feed') }}</h2>
            @forelse ($feed as $r)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="flex items-center gap-2 text-sm">
                            @include('partials.employee-avatar', ['employee' => $r->to, 'size' => 'size-8'])
                            <span><span class="font-medium">{{ __('engagement.recognised_by', ['from' => $r->from->display_name, 'to' => $r->to->display_name]) }}</span>
                                <span class="block text-xs text-ink-subtle">{{ $r->created_at->diffForHumans() }}</span></span>
                        </p>
                        <span class="badge bg-brand/10 text-brand">{{ __('engagement.badges.'.$r->badge) }}</span>
                    </div>
                    <p class="mt-3 whitespace-pre-line text-sm">{{ $r->message }}</p>
                    @can('engagement.manage')
                        <form method="POST" action="{{ route('tenant.engagement.recognitions.destroy', $r->id) }}" class="mt-2">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('engagement.remove') }}</button></form>
                    @endcan
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('engagement.empty') }}</p>
            @endforelse
            {{ $feed->links() }}
        </div>

        <aside class="space-y-6">
            <section class="card p-6" aria-labelledby="cel-h">
                <h2 id="cel-h" class="font-semibold">{{ __('engagement.celebrations') }}</h2>
                <ul class="mt-3 space-y-3 text-sm">
                    @forelse ($celebrations as $c)
                        <li class="flex items-center gap-3">
                            <i data-lucide="{{ $c['kind'] === 'birthday' ? 'cake' : 'party-popper' }}" class="size-4 text-brand"></i>
                            <span class="flex-1">{{ $c['employee']->display_name }}<span class="block text-xs text-ink-subtle">{{ $c['kind'] === 'birthday' ? __('engagement.birthday') : trans_choice('engagement.anniversary', $c['years'], ['years' => $c['years']]) }}</span></span>
                            <span class="text-xs {{ $c['days'] === 0 ? 'font-semibold text-brand' : 'text-ink-subtle' }}">{{ $c['days'] === 0 ? __('engagement.today') : $c['date']->format('d M') }}</span>
                        </li>
                    @empty
                        <li class="text-ink-subtle">{{ __('engagement.no_celebrations') }}</li>
                    @endforelse
                </ul>
            </section>
            @if ($leaders->isNotEmpty())
                <section class="card p-6" aria-labelledby="top-h">
                    <h2 id="top-h" class="font-semibold">{{ __('engagement.top') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ($leaders as $l)<li class="flex justify-between"><span>{{ $l['employee']->display_name }}</span><span class="tabular-nums text-ink-muted">{{ $l['count'] }}</span></li>@endforeach
                    </ol>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.tenant>
