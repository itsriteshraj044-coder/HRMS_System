<x-layouts.tenant :title="__('lifecycle.my_title')">
    <x-ui.page-header :title="__('lifecycle.my_title')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6" aria-labelledby="mt-h">
                <h2 id="mt-h" class="font-semibold">{{ __('lifecycle.my_tasks') }}</h2>
                <ul class="mt-3 divide-y divide-line">
                    @forelse ($myTasks as $t)
                        @include('tenant.lifecycle.partials.task', ['task' => $t, 'canToggle' => true, 'context' => __('lifecycle.types.'.$t->checklist->type)])
                    @empty
                        <li class="py-3 text-sm text-ink-subtle">{{ __('lifecycle.no_tasks') }}</li>
                    @endforelse
                </ul>
            </section>

            @if ($teamTasks->isNotEmpty())
                <section class="card p-6" aria-labelledby="tt-h">
                    <h2 id="tt-h" class="font-semibold">{{ __('lifecycle.team_tasks') }}</h2>
                    <ul class="mt-3 divide-y divide-line">
                        @foreach ($teamTasks as $t)
                            @include('tenant.lifecycle.partials.task', ['task' => $t, 'canToggle' => true, 'context' => $t->checklist->employee->display_name.' · '.__('lifecycle.types.'.$t->checklist->type)])
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            @if ($resignations->isNotEmpty())
                <section class="card p-6" aria-labelledby="res-h">
                    <h2 id="res-h" class="font-semibold">{{ __('lifecycle.my_resignations') }}</h2>
                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($resignations as $r)
                            <li class="rounded-lg border border-line p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span>{{ $r->submitted_on->toDateString() }} → {{ ($r->approved_last_day ?? $r->requested_last_day)->toDateString() }}</span>
                                    @include('partials.claim-status', ['status' => $r->status === 'accepted' ? 'approved' : $r->status, 'label' => __('lifecycle.statuses.'.$r->status)])
                                </div>
                                @if ($r->decision_note)<p class="mt-1 text-xs text-ink-subtle">{{ $r->decision_note }}</p>@endif
                                @if ($r->status === 'pending')
                                    <form method="POST" action="{{ route('tenant.lifecycle.resign.withdraw', $r->id) }}" class="mt-2">@csrf<button class="text-sm text-danger hover:underline">{{ __('lifecycle.withdraw') }}</button></form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($canResign && ! $resignations->contains('status', 'pending') && ! $resignations->contains('status', 'accepted'))
                <section class="card p-6" aria-labelledby="rn-h">
                    <h2 id="rn-h" class="font-semibold">{{ __('lifecycle.resign') }}</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ __('lifecycle.resign_help') }}</p>
                    <form method="POST" action="{{ route('tenant.lifecycle.resign') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.input name="requested_last_day" type="date" :min="now()->toDateString()" :label="__('lifecycle.last_day')" required />
                        <x-ui.textarea name="reason" :label="__('lifecycle.reason')" rows="4" required />
                        <button class="btn-danger w-full">{{ __('lifecycle.resign') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts.tenant>
