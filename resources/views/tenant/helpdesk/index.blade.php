<x-layouts.tenant :title="__('helpdesk.title')">
    <x-ui.page-header :title="__('helpdesk.title')">
        <x-slot:actions>
            @if ($agent)
                <a href="?view=mine" class="btn-secondary {{ ! $queue ? 'border-brand text-brand' : '' }}">{{ __('helpdesk.my_tickets') }}</a>
                <a href="?" class="btn-secondary {{ $queue ? 'border-brand text-brand' : '' }}">{{ __('helpdesk.queue') }}</a>
                <a href="{{ route('tenant.helpdesk.categories') }}" class="btn-secondary">{{ __('helpdesk.categories') }}</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($queue && $stats)
        <div class="grid gap-4 sm:grid-cols-3">
            <a href="?" class="card p-4"><p class="text-sm text-ink-muted">{{ __('helpdesk.open_count') }}</p><p class="text-2xl font-semibold tabular-nums">{{ $stats['open'] }}</p></a>
            <div class="card p-4"><p class="text-sm text-ink-muted">{{ __('helpdesk.overdue_count') }}</p><p class="text-2xl font-semibold tabular-nums {{ $stats['overdue'] ? 'text-danger' : '' }}">{{ $stats['overdue'] }}</p></div>
            <a href="?assigned=none" class="card p-4"><p class="text-sm text-ink-muted">{{ __('helpdesk.unassigned_count') }}</p><p class="text-2xl font-semibold tabular-nums">{{ $stats['unassigned'] }}</p></a>
        </div>
        <nav class="flex flex-wrap gap-2">
            <a href="?" class="btn-secondary px-3 py-1.5 text-xs">{{ __('helpdesk.filters.all') }}</a>
            <a href="?assigned=me" class="btn-secondary px-3 py-1.5 text-xs">{{ __('helpdesk.filters.me') }}</a>
            <a href="?assigned=none" class="btn-secondary px-3 py-1.5 text-xs">{{ __('helpdesk.filters.none') }}</a>
            @foreach (['resolved', 'closed'] as $s)<a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('helpdesk.statuses.'.$s) }}</a>@endforeach
        </nav>
    @endif

    <div class="grid gap-6 {{ ! $queue && $me ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-2 {{ ! $queue && $me ? 'lg:col-span-2' : '' }}">
            @forelse ($tickets as $t)
                <a href="{{ route('tenant.helpdesk.show', $t) }}" class="card flex flex-wrap items-center justify-between gap-3 p-4 transition hover:border-brand">
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ $t->subject }}</p>
                        <p class="text-xs text-ink-subtle">{{ $t->number }} · {{ $t->category?->name ?? __('helpdesk.no_category') }}@if ($queue) · {{ $t->employee->display_name }} · {{ $t->assignee?->name ?? __('helpdesk.unassigned') }}@endif</p>
                    </div>
                    <span class="flex items-center gap-2 text-xs">
                        @if ($t->isOverdue())<span class="badge bg-danger/10 text-danger">{{ __('helpdesk.overdue') }}</span>@endif
                        <span class="text-ink-muted">{{ __('helpdesk.priorities.'.$t->priority) }}</span>
                        <span class="badge bg-surface-sunken text-ink-muted">{{ __('helpdesk.statuses.'.$t->status) }}</span>
                    </span>
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('helpdesk.none') }}</p>
            @endforelse
            {{ $tickets->links() }}
        </div>

        @if (! $queue && $me)
            @can('helpdesk.submit')
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('helpdesk.new') }}</h2>
                    <form method="POST" action="{{ route('tenant.helpdesk.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>@csrf
                        @if ($categories)<x-ui.select name="ticket_category_id" :label="__('helpdesk.category')" :options="$categories" :placeholder="__('helpdesk.no_category')" />@endif
                        <x-ui.input name="subject" :label="__('helpdesk.subject')" required />
                        <x-ui.textarea name="description" :label="__('helpdesk.description')" rows="5" required />
                        <x-ui.select name="priority" :label="__('helpdesk.priority')" :options="__('helpdesk.priorities')" value="normal" />
                        <div>
                            <label for="att" class="label">{{ __('helpdesk.attachment') }}</label>
                            <input id="att" type="file" name="attachment" class="field py-1.5">
                            @error('attachment')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn-primary w-full">{{ __('helpdesk.new') }}</button>
                    </form>
                </section>
            @endcan
        @endif
    </div>
</x-layouts.tenant>
