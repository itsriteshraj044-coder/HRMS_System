<x-layouts.tenant :title="__('learning.title')">
    <x-ui.page-header :title="__('learning.title')">
        <x-slot:actions>
            @can('learning.manage')<a href="{{ route('tenant.learning.courses') }}" class="btn-secondary">{{ __('learning.manage') }}</a>@endcan
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="mine-h">
        <h2 id="mine-h" class="mb-3 font-semibold">{{ __('learning.my_learning') }}</h2>
        <div class="grid gap-3 md:grid-cols-2">
            @forelse ($mine as $a)
                @include('tenant.learning.partials.assignment', ['a' => $a])
            @empty
                <p class="card p-6 text-sm text-ink-subtle md:col-span-2">{{ __('learning.nothing_assigned') }}</p>
            @endforelse
        </div>
    </section>

    <section aria-labelledby="cat-h" class="space-y-3">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="cat-h" class="font-semibold">{{ __('learning.catalogue') }}</h2>
            <form method="GET" class="flex gap-2" role="search">
                <label for="q" class="sr-only">{{ __('learning.search') }}</label>
                <input id="q" name="q" value="{{ $q }}" placeholder="{{ __('learning.search') }}" class="field">
                <button class="btn-secondary">{{ __('common.search') }}</button>
            </form>
        </div>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($courses as $c)
                <a href="{{ route('tenant.learning.show', $c) }}" class="card block p-5 transition hover:border-brand">
                    <p class="text-xs text-ink-subtle">{{ collect([$c->category, $c->duration_minutes ? __('learning.minutes', ['count' => $c->duration_minutes]) : null])->filter()->implode(' · ') ?: '—' }}</p>
                    <h3 class="mt-1 font-medium">{{ $c->title }}</h3>
                    @if ($c->description)<p class="mt-1 line-clamp-2 text-sm text-ink-muted">{{ $c->description }}</p>@endif
                    <div class="mt-2 flex gap-2">
                        @if ($c->is_mandatory)<span class="badge bg-warning/10 text-warning">{{ __('learning.mandatory') }}</span>@endif
                        @if (in_array($c->id, $assignedIds, true))<span class="badge bg-brand/10 text-brand">{{ __('learning.enrolled') }}</span>@endif
                    </div>
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle sm:col-span-2 lg:col-span-3">{{ __('learning.no_courses') }}</p>
            @endforelse
        </div>
        {{ $courses->links() }}
    </section>
</x-layouts.tenant>
