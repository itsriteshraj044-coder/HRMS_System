<x-layouts.tenant :title="__('workflows.inbox')">
    <x-ui.page-header :title="__('workflows.inbox')" />
    <section class="space-y-2" aria-labelledby="in-h">
        <h2 id="in-h" class="sr-only">{{ __('workflows.inbox') }}</h2>
        @forelse ($pending as $i)
            <a href="{{ route('tenant.workflows.show', $i->id) }}" class="card flex flex-wrap items-center justify-between gap-3 p-4 transition hover:border-brand">
                <span><span class="font-medium">{{ $i->summary }}</span>
                    <span class="block text-xs text-ink-subtle">{{ $i->workflow->name }} · {{ __('workflows.requested_by', ['name' => $i->employee?->display_name ?? $i->requester?->name ?? '—']) }} · {{ $i->created_at->diffForHumans() }}</span></span>
                <span class="btn-secondary px-3 py-1.5 text-xs">{{ __('workflows.approve') }} / {{ __('workflows.reject') }}</span>
            </a>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('workflows.inbox_empty') }}</p>
        @endforelse
    </section>
    <section class="card p-6" aria-labelledby="my-h">
        <h2 id="my-h" class="font-semibold">{{ __('workflows.my_requests') }}</h2>
        <ul class="mt-3 divide-y divide-line text-sm">
            @forelse ($mine as $i)
                <li class="flex items-center justify-between gap-3 py-2">
                    <a href="{{ route('tenant.workflows.show', $i->id) }}" class="text-brand hover:underline">{{ $i->summary }}</a>
                    @include('partials.claim-status', ['status' => $i->status === 'cancelled' ? 'withdrawn' : $i->status, 'label' => __('workflows.statuses.'.$i->status)])
                </li>
            @empty
                <li class="py-2 text-ink-subtle">{{ __('workflows.no_requests') }}</li>
            @endforelse
        </ul>
    </section>
    <section class="card p-6" aria-labelledby="dl-h">
        <h2 id="dl-h" class="font-semibold">{{ __('workflows.delegation.title') }}</h2>
        <p class="mt-1 text-xs text-ink-subtle">{{ __('workflows.delegation.help') }}</p>
        <ul class="mt-3 divide-y divide-line text-sm">
            @foreach ($delegations as $d)
                <li class="flex items-center justify-between gap-3 py-2">
                    <span>{{ __('workflows.delegation.row', ['name' => $d->delegate?->name, 'from' => $d->starts_on->toFormattedDateString(), 'to' => $d->ends_on->toFormattedDateString()]) }}@if ($d->reason) <span class="text-ink-subtle">· {{ $d->reason }}</span>@endif</span>
                    <form method="POST" action="{{ route('tenant.workflows.delegations.destroy', $d->id) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('workflows.remove') }}</button></form>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('tenant.workflows.delegations.store') }}" class="mt-4 grid gap-3 sm:grid-cols-4 sm:items-end" novalidate>@csrf
            <x-ui.select name="delegate_user_id" :label="__('workflows.delegation.delegate')" :options="$colleagues" placeholder="—" required />
            <x-ui.input name="starts_on" type="date" :label="__('workflows.delegation.from')" :value="today()->toDateString()" required />
            <x-ui.input name="ends_on" type="date" :label="__('workflows.delegation.to')" :value="today()->addWeek()->toDateString()" required />
            <x-ui.input name="reason" :label="__('workflows.delegation.reason')" />
            <div class="sm:col-span-4"><button class="btn-secondary">{{ __('workflows.delegation.add') }}</button></div>
        </form>
    </section>
</x-layouts.tenant>
