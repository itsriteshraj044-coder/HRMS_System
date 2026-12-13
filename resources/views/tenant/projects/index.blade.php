<x-layouts.tenant :title="__('projects.title')">
    <x-ui.page-header :title="__('projects.title')">
        <x-slot:actions>
            @can('projects.manage')<a href="{{ route('tenant.projects.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('projects.new') }}</a>@endcan
        </x-slot:actions>
    </x-ui.page-header>
    <nav class="flex gap-2">
        @foreach (\App\Models\Project::STATUSES as $s)
            <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ __('projects.statuses.'.$s) }}</a>
        @endforeach
    </nav>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($projects as $p)
            @php $pct = $p->tasks_count ? (int) round($p->done_count * 100 / $p->tasks_count) : 0; @endphp
            <a href="{{ route('tenant.projects.show', $p) }}" class="card block p-5 transition hover:border-brand">
                <p class="text-xs font-medium text-ink-subtle">{{ $p->code }}@if ($p->is_billable) · {{ __('projects.billable') }}@endif</p>
                <h2 class="mt-1 font-semibold">{{ $p->name }}</h2>
                <p class="text-sm text-ink-muted">{{ collect([$p->client, $p->manager?->display_name])->filter()->implode(' · ') ?: '—' }}</p>
                <div class="mt-3 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ $pct }}%"></div></div>
                <p class="mt-1 text-xs text-ink-muted">{{ __('projects.progress', ['done' => $p->done_count, 'total' => $p->tasks_count]) }} · {{ __('projects.members') }}: {{ $p->members_count }}</p>
            </a>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle sm:col-span-2 lg:col-span-3">{{ __('projects.none') }}</p>
        @endforelse
    </div>
    {{ $projects->links() }}
</x-layouts.tenant>
