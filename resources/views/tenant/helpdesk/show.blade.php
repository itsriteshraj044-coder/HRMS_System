@php $tz = app(\App\Support\Tenancy\TenantContext::class)->get()->timezone; @endphp
<x-layouts.tenant :title="$ticket->number.' — '.$ticket->subject">
    <x-ui.page-header :title="$ticket->subject" :subtitle="$ticket->number.' · '.($ticket->category?->name ?? __('helpdesk.no_category')).' · '.__('helpdesk.priorities.'.$ticket->priority)">
        <x-slot:actions>
            <a href="{{ route('tenant.helpdesk.index') }}" class="btn-secondary">{{ __('helpdesk.title') }}</a>
            @if ($ticket->isOverdue())<span class="badge bg-danger/10 text-danger">{{ __('helpdesk.overdue') }}</span>@endif
            <span class="badge bg-surface-sunken text-ink-muted">{{ __('helpdesk.statuses.'.$ticket->status) }}</span>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <article class="card p-5">
                <p class="text-xs text-ink-subtle">{{ $ticket->employee->display_name }} · {{ $ticket->created_at->setTimezone($tz)->format('d M Y H:i') }}</p>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $ticket->description }}</p>
            </article>
            @foreach ($messages as $m)
                <article class="card p-5 {{ $m->is_internal ? 'border-warning/40 bg-warning/5' : '' }}">
                    <p class="text-xs text-ink-subtle">{{ $m->user?->name ?? '—' }} · {{ $m->created_at->setTimezone($tz)->format('d M Y H:i') }}
                        @if ($m->is_internal)<span class="badge ms-1 bg-warning/10 text-warning">{{ __('helpdesk.internal_badge') }}</span>@endif</p>
                    @if ($m->body !== '—')<p class="mt-2 whitespace-pre-line text-sm">{{ $m->body }}</p>@endif
                    @if ($m->attachment_path)<a href="{{ route('tenant.helpdesk.attachment', $m->id) }}" class="mt-2 inline-flex items-center gap-1 text-sm text-brand hover:underline" target="_blank" rel="noopener"><i data-lucide="paperclip" class="size-4"></i>{{ $m->attachment_name }}</a>@endif
                </article>
            @endforeach

            @if ($ticket->status !== 'closed')
                <section class="card p-5">
                    <form method="POST" action="{{ route('tenant.helpdesk.reply', $ticket) }}" enctype="multipart/form-data" class="space-y-3" novalidate>@csrf
                        <x-ui.textarea name="body" :label="__('helpdesk.reply')" rows="4" required />
                        <input type="file" name="attachment" class="field py-1.5" aria-label="{{ __('helpdesk.attachment') }}">
                        @error('attachment')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        @if ($agent && ! $isRequester)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="internal" value="1" class="accent-[var(--brand-primary)]"> {{ __('helpdesk.internal') }}</label>
                        @endif
                        <button class="btn-primary">{{ __('helpdesk.send') }}</button>
                    </form>
                </section>
            @endif
            @if ($isRequester && $ticket->status === 'resolved')
                <form method="POST" action="{{ route('tenant.helpdesk.rate', $ticket) }}" class="card flex flex-wrap items-end gap-3 p-5">@csrf
                    <div class="w-48"><x-ui.select name="satisfaction" :label="__('helpdesk.rate')" :options="[5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★']" value="5" /></div>
                    <button class="btn-secondary">{{ __('common.save') }}</button>
                </form>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card p-5 text-sm">
                <dl class="space-y-2">
                    <div><dt class="text-ink-muted">{{ __('helpdesk.requester') }}</dt><dd>{{ $ticket->employee->display_name }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('helpdesk.assignee') }}</dt><dd>{{ $ticket->assignee?->name ?? __('helpdesk.unassigned') }}</dd></div>
                    @if ($ticket->due_at)<div><dt class="text-ink-muted">SLA</dt><dd class="{{ $ticket->isOverdue() ? 'text-danger' : '' }}">{{ __('helpdesk.due', ['date' => $ticket->due_at->setTimezone($tz)->format('d M Y H:i')]) }}</dd></div>@endif
                    @if ($ticket->satisfaction)<div><dd>{{ __('helpdesk.satisfaction', ['n' => $ticket->satisfaction]) }}</dd></div>@endif
                </dl>
            </section>
            @if ($agent)
                <section class="card p-5">
                    <h2 class="font-semibold">{{ __('helpdesk.update') }}</h2>
                    <form method="POST" action="{{ route('tenant.helpdesk.update', $ticket) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')
                        <x-ui.select name="status" :label="__('helpdesk.status')" :options="__('helpdesk.statuses')" :value="$ticket->status" />
                        <x-ui.select name="assigned_user_id" :label="__('helpdesk.assignee')" :options="$agents" :value="$ticket->assigned_user_id" :placeholder="__('helpdesk.unassigned')" />
                        <button class="btn-secondary w-full">{{ __('helpdesk.update') }}</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.tenant>
