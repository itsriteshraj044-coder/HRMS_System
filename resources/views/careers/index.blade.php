<x-layouts.public :tenant="$tenant" :title="__('careers.title').' — '.$tenant->name">
    <div>
        <h1 class="text-3xl font-semibold tracking-tight">{{ __('careers.heading', ['company' => $tenant->name]) }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('careers.intro') }}</p>
    </div>
    <div class="space-y-3">
        @forelse ($openings as $o)
            <a href="{{ route('tenant.careers.show', $o->slug) }}" class="card block p-5 transition hover:border-brand">
                <h2 class="text-lg font-medium">{{ $o->title }}</h2>
                <p class="mt-1 text-sm text-ink-muted">
                    {{ collect([$o->department?->name, $o->location ?: $o->branch?->name, __('employees.types.'.$o->employment_type)])->filter()->implode(' · ') }}
                </p>
                @if ($o->closes_on)<p class="mt-1 text-xs text-ink-subtle">{{ __('careers.closes', ['date' => $o->closes_on->toFormattedDateString()]) }}</p>@endif
            </a>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('careers.none') }}</p>
        @endforelse
    </div>
</x-layouts.public>
