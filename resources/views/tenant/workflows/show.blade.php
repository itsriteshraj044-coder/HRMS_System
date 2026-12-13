<x-layouts.tenant :title="$instance->summary">
    <x-ui.page-header :title="$instance->summary" :subtitle="$instance->workflow->name.' · '.__('workflows.requested_by', ['name' => $instance->employee?->display_name ?? $instance->requester?->name ?? '—'])">
        <x-slot:actions>
            <a href="{{ $subjectUrl }}" class="btn-secondary">{{ __('workflows.open_request') }}</a>
            @include('partials.claim-status', ['status' => $instance->status === 'cancelled' ? 'withdrawn' : $instance->status, 'label' => __('workflows.statuses.'.$instance->status)])
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2" aria-labelledby="h-h">
            <h2 id="h-h" class="font-semibold">{{ __('workflows.history') }}</h2>
            <ol class="mt-3 space-y-3">
                @foreach ($steps as $s)
                    @php $acts = $instance->actions->where('position', $s->position); $current = $instance->status === 'pending' && $instance->current_position === $s->position; @endphp
                    <li class="rounded-lg border p-3 text-sm {{ $current ? 'border-brand' : 'border-line' }}">
                        <p class="font-medium">{{ __('workflows.step_of', ['n' => $loop->iteration, 'total' => $steps->count()]) }} — {{ $s->name }}</p>
                        @foreach ($acts as $a)
                            <p class="mt-1 text-ink-muted">{{ __('workflows.decisions.'.$a->decision) }} · {{ $a->user?->name ?? __('workflows.system') }}@if ($a->onBehalfOf) {{ __('workflows.on_behalf', ['name' => $a->onBehalfOf->name]) }}@endif · {{ $a->created_at?->toDayDateTimeString() }}</p>
                            @if ($a->comment)<p class="text-xs text-ink-subtle">“{{ $a->comment }}”</p>@endif
                        @endforeach
                        @if ($current && $approvers->isNotEmpty())<p class="mt-1 text-xs text-ink-subtle">{{ __('workflows.current_approvers', ['names' => $approvers->pluck('name')->implode(', ')]) }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
        <div class="space-y-6">
            @if ($canAct)
                <form method="POST" action="{{ route('tenant.workflows.act', $instance->id) }}" class="card space-y-3 p-6" novalidate>@csrf
                    <x-ui.textarea name="comment" :label="__('workflows.comment')" rows="3" />
                    <div class="flex gap-2">
                        <button name="decision" value="approve" class="btn-primary flex-1">{{ __('workflows.approve') }}</button>
                        <button name="decision" value="reject" class="btn-secondary flex-1">{{ __('workflows.reject') }}</button>
                    </div>
                </form>
            @endif
            @if ($instance->status === 'pending' && $instance->requester_user_id === auth()->id())
                <form method="POST" action="{{ route('tenant.workflows.cancel', $instance->id) }}" class="card p-6">@csrf<button class="btn-secondary w-full text-danger">{{ __('workflows.withdraw') }}</button></form>
            @endif
        </div>
    </div>
</x-layouts.tenant>
