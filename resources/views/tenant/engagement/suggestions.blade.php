<x-layouts.tenant :title="__('engagement.suggestions')">
    <x-ui.page-header :title="__('engagement.suggestions')">
        <x-slot:actions><a href="{{ route('tenant.engagement.index') }}" class="btn-secondary">{{ __('engagement.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    @if ($manage)
        <nav class="flex flex-wrap gap-2">
            <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('engagement.all') }}</a>
            @foreach (\App\Models\Suggestion::STATUSES as $s)<a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('engagement.statuses.'.$s) }}</a>@endforeach
        </nav>
    @endif
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($suggestions as $s)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-medium">{{ $s->title }}</h2>
                        <span class="badge bg-surface-sunken text-ink-muted">{{ __('engagement.statuses.'.$s->status) }}</span>
                    </div>
                    <p class="mt-1 text-xs text-ink-subtle">{{ $s->employee?->display_name ?? __('engagement.anonymous_label') }} · {{ $s->created_at->toFormattedDateString() }}</p>
                    <p class="mt-2 whitespace-pre-line text-sm">{{ $s->body }}</p>
                    @if ($s->response)<p class="mt-3 rounded-lg bg-surface-sunken p-3 text-sm"><span class="font-medium">{{ __('engagement.response') }}:</span> {{ $s->response }}</p>@endif
                    @if ($manage)
                        <form method="POST" action="{{ route('tenant.engagement.suggestions.respond', $s->id) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf @method('PUT')
                            <select name="status" class="field" aria-label="{{ __('engagement.statuses.new') }}">@foreach (\App\Models\Suggestion::STATUSES as $st)<option value="{{ $st }}" @selected($s->status === $st)>{{ __('engagement.statuses.'.$st) }}</option>@endforeach</select>
                            <input name="response" value="{{ $s->response }}" placeholder="{{ __('engagement.response') }}" class="field sm:col-span-2" aria-label="{{ __('engagement.response') }}">
                            <button class="btn-secondary">{{ __('engagement.respond') }}</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('engagement.no_suggestions') }}</p>
            @endforelse
            {{ $suggestions->links() }}
        </div>
        @if ($me)
            @can('engagement.participate')
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('engagement.suggest') }}</h2>
                    <form method="POST" action="{{ route('tenant.engagement.suggest') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.input name="title" :label="__('engagement.title_field')" required />
                        <x-ui.textarea name="body" :label="__('engagement.body')" rows="5" required />
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="anonymous" value="1" class="mt-1 accent-[var(--brand-primary)]"> {{ __('engagement.anonymous') }}</label>
                        <button class="btn-primary w-full">{{ __('engagement.submit') }}</button>
                    </form>
                </section>
            @endcan
        @endif
    </div>
</x-layouts.tenant>
