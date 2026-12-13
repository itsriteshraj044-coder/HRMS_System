<x-layouts.tenant :title="__('performance.cycles')">
    <x-ui.page-header :title="__('performance.cycles')">
        <x-slot:actions><a href="{{ route('tenant.performance.index') }}" class="btn-secondary">{{ __('performance.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($cycles as $c)
                @php $pct = $c->reviews_count ? (int) round($c->completed_count * 100 / $c->reviews_count) : 0; @endphp
                <a href="{{ route('tenant.performance.cycles.show', $c->id) }}" class="card block p-5 transition hover:border-brand">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $c->name }}</p>
                        @include('partials.claim-status', ['status' => $c->status === 'active' ? 'open' : ($c->status === 'closed' ? 'closed' : 'draft'), 'label' => __('performance.cycle_statuses.'.$c->status)])
                    </div>
                    <p class="mt-1 text-xs text-ink-subtle">{{ __('performance.period', ['from' => $c->period_start->toFormattedDateString(), 'to' => $c->period_end->toFormattedDateString()]) }}
                        @if ($c->due_on) · {{ __('performance.due', ['date' => $c->due_on->toFormattedDateString()]) }}@endif</p>
                    @if ($c->reviews_count)
                        <div class="mt-3 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ $pct }}%"></div></div>
                        <p class="mt-1 text-xs text-ink-muted">{{ __('performance.progress', ['done' => $c->completed_count, 'total' => $c->reviews_count]) }}</p>
                    @endif
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('performance.no_cycles') }}</p>
            @endforelse
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('performance.new_cycle') }}</h2>
            <form method="POST" action="{{ route('tenant.performance.cycles.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('performance.name')" placeholder="H1 {{ now()->year }}" required />
                <x-ui.input name="period_start" type="date" :label="__('performance.period_start')" required />
                <x-ui.input name="period_end" type="date" :label="__('performance.period_end')" required />
                <x-ui.input name="due_on" type="date" :label="__('performance.due_on')" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="self_review" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('performance.with_self_review') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="feedback_enabled" value="1" class="accent-[var(--brand-primary)]"> {{ __('performance.feedback_enabled') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="feedback_anonymous" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('performance.feedback_anonymous') }}</label>
                <x-ui.textarea name="rating_scale" :label="__('performance.rating_scale')" :hint="__('performance.rating_scale_hint')" rows="5" />
                <button class="btn-primary w-full">{{ __('performance.new_cycle') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
