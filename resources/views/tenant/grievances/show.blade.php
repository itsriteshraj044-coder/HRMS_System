<x-layouts.tenant :title="$g->number">
    <x-ui.page-header :title="$g->number.' — '.$g->subject" :subtitle="__('grievances.categories.'.$g->category).' · '.$g->created_at->toFormattedDateString()">
        <x-slot:actions>
            <a href="{{ route('tenant.grievances.index') }}" class="btn-secondary">{{ __('grievances.title') }}</a>
            <span class="badge bg-surface-sunken text-ink-muted">{{ __('grievances.statuses.'.$g->status) }}</span>
        </x-slot:actions>
    </x-ui.page-header>
    <p class="card p-4 text-sm text-ink-muted">{{ __('grievances.confidential') }}</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <article class="card p-6">
                <dl class="mb-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-muted">{{ __('grievances.reporter') }}</dt><dd>{{ $g->employee->display_name }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('grievances.fields.incident_date') }}</dt><dd>{{ $g->incident_date?->toFormattedDateString() ?? '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('grievances.handler') }}</dt><dd>{{ $g->assignee?->name ?? __('grievances.unassigned') }}</dd></div>
                    @if ($g->against)<div class="sm:col-span-3"><dt class="text-ink-muted">{{ __('grievances.fields.against') }}</dt><dd>{{ $g->against }}</dd></div>@endif
                </dl>
                <p class="whitespace-pre-line text-sm">{{ $g->description }}</p>
                @if ($g->resolution)<div class="mt-4 rounded-lg bg-surface-sunken p-4 text-sm"><p class="font-medium">{{ __('grievances.resolution') }}</p><p class="mt-1 whitespace-pre-line">{{ $g->resolution }}</p></div>@endif
            </article>

            <h2 class="font-semibold">{{ __('grievances.conversation') }}</h2>
            @foreach ($notes as $n)
                <article class="card p-4 {{ $n->is_internal ? 'border-warning/40 bg-warning/5' : '' }}">
                    <p class="text-xs text-ink-subtle">{{ $n->user?->name ?? '—' }} · {{ $n->created_at->toDayDateTimeString() }}@if ($n->is_internal) · <span class="text-warning">{{ __('grievances.internal_badge') }}</span>@endif</p>
                    <p class="mt-1 whitespace-pre-line text-sm">{{ $n->body }}</p>
                </article>
            @endforeach
            @unless (in_array($g->status, ['closed'], true))
                <form method="POST" action="{{ route('tenant.grievances.note', $g) }}" class="card space-y-3 p-5" novalidate>@csrf
                    <x-ui.textarea name="body" :label="__('grievances.add_note')" rows="3" required />
                    @if ($manage)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="internal" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('grievances.internal') }}</label>@endif
                    <button class="btn-secondary">{{ __('grievances.add_note') }}</button>
                </form>
            @endunless
        </div>

        @if ($manage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('grievances.update') }}</h2>
                <form method="POST" action="{{ route('tenant.grievances.update', $g) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')
                    <x-ui.select name="status" :label="__('disciplinary.fields.status')" :options="__('grievances.statuses')" :value="$g->status" />
                    <x-ui.select name="assigned_user_id" :label="__('grievances.handler')" :options="$handlers" :value="$g->assigned_user_id" :placeholder="__('grievances.unassigned')" />
                    <x-ui.textarea name="resolution" :label="__('grievances.resolution')" :value="$g->resolution" rows="4" />
                    <button class="btn-primary w-full">{{ __('grievances.update') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
