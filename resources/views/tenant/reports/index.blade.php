<x-layouts.tenant :title="__('reports.title')">
    <x-ui.page-header :title="__('reports.title')" :subtitle="__('reports.scope_note')">
        <x-slot:actions><a href="{{ route('tenant.reports.dashboard') }}" class="btn-secondary">{{ __('reports.analytics') }}</a></x-slot:actions>
    </x-ui.page-header>
    <section aria-labelledby="std-h">
        <h2 id="std-h" class="mb-3 font-semibold">{{ __('reports.standard') }}</h2>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (array_keys($catalogue) as $key)
                <a href="{{ route('tenant.reports.show', $key) }}" class="card block p-5 transition hover:border-brand">
                    <p class="font-medium">{{ __('reports.catalogue.'.$key)[0] }}</p>
                    <p class="mt-1 text-sm text-ink-muted">{{ __('reports.catalogue.'.$key)[1] }}</p>
                </a>
            @endforeach
            <a href="{{ route('tenant.reports.builder') }}" class="card block border-brand/40 p-5 transition hover:border-brand">
                <p class="font-medium">{{ __('reports.builder') }}</p>
                <p class="mt-1 text-sm text-ink-muted">{{ __('reports.builder_help') }}</p>
            </a>
        </div>
    </section>
    <section class="card p-6" aria-labelledby="sv-h">
        <h2 id="sv-h" class="font-semibold">{{ __('reports.saved_reports') }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
            @forelse ($saved as $r)
                <li class="flex items-center justify-between gap-3 py-2">
                    <a href="{{ route('tenant.reports.builder', ['saved' => $r->id]) }}" class="text-brand hover:underline">{{ $r->name }}</a>
                    <span class="flex items-center gap-3 text-xs text-ink-subtle">@if ($r->is_shared){{ __('reports.shared') }}@endif
                        @if ($r->user_id === auth()->id() || auth()->user()->can('reports.manage'))
                            <form method="POST" action="{{ route('tenant.reports.saved.destroy', $r->id) }}">@csrf @method('DELETE')<button class="text-danger hover:underline">{{ __('reports.delete') }}</button></form>
                        @endif</span>
                </li>
            @empty
                <li class="py-2 text-ink-subtle">{{ __('reports.no_saved') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.tenant>
