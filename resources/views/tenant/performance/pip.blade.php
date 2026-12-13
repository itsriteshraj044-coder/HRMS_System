@php $p = fn ($k) => __('performance.pip.'.$k); $open = $plan->isOpen(); @endphp
<x-layouts.tenant :title="$plan->title">
    <x-ui.page-header :title="$plan->title" :subtitle="$plan->employee->display_name.' · '.$plan->start_date->toFormattedDateString().' – '.$plan->end_date->toFormattedDateString()">
        <x-slot:actions>
            <a href="{{ route('tenant.performance.pips') }}" class="btn-secondary">{{ $p('title') }}</a>
            @include('partials.claim-status', ['status' => $open ? 'pending' : ($plan->status === 'succeeded' ? 'approved' : 'closed'), 'label' => $p('statuses.'.$plan->status)])
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <h2 class="font-semibold">{{ $p('reason') }}</h2>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $plan->reason }}</p>
                @if ($plan->outcome)<h3 class="mt-4 text-sm font-medium">{{ $p('outcome') }}</h3><p class="whitespace-pre-line text-sm">{{ $plan->outcome }}</p>@endif
                <p class="mt-3 text-xs text-ink-subtle">{{ $p('owner') }}: {{ $plan->owner?->display_name ?? '—' }}</p>
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ $p('objectives') }}</h2>
                <ul class="mt-3 space-y-3 text-sm">
                    @foreach ($plan->objectives as $o)
                        <li class="rounded-lg border border-line p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium">{{ $o->objective }}</span>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('tenant.performance.pips.objectives.update', [$plan->id, $o->id]) }}" class="flex gap-2">@csrf @method('PUT')
                                        <select name="status" class="field py-1 text-xs" aria-label="{{ $p('status') }}" x-data x-on:change="$el.form.requestSubmit()">
                                            @foreach (__('performance.pip.objective_statuses') as $k => $l)<option value="{{ $k }}" @selected($o->status === $k)>{{ $l }}</option>@endforeach
                                        </select><noscript><button class="btn-secondary px-2 py-1 text-xs">{{ __('common.save') }}</button></noscript>
                                    </form>
                                @else
                                    <span class="text-xs text-ink-muted">{{ $p('objective_statuses.'.$o->status) }}</span>
                                @endif
                            </div>
                            @if ($o->success_criteria)<p class="mt-1 whitespace-pre-line text-ink-muted">{{ $o->success_criteria }}</p>@endif
                            @if ($o->due_date)<p class="mt-1 text-xs text-ink-subtle">{{ $p('due_date') }}: {{ $o->due_date->toFormattedDateString() }}</p>@endif
                        </li>
                    @endforeach
                </ul>
                @if ($canManage && $open)
                    <form method="POST" action="{{ route('tenant.performance.pips.objectives.store', $plan->id) }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                        <div class="sm:col-span-2"><x-ui.input name="objective" :label="$p('objective')" required /></div>
                        <x-ui.textarea name="success_criteria" :label="$p('success_criteria')" rows="2" />
                        <x-ui.input name="due_date" type="date" :label="$p('due_date')" />
                        <div><button class="btn-secondary">{{ $p('add_objective') }}</button></div>
                    </form>
                @endif
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ $p('checkins') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($plan->checkins as $c)
                        <li class="py-2"><p class="text-xs text-ink-subtle">{{ $c->checkin_date->toFormattedDateString() }} · {{ $c->user?->name }}</p><p class="whitespace-pre-line">{{ $c->notes }}</p></li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ $p('no_checkins') }}</li>
                    @endforelse
                </ul>
                @if ($canManage && $open)
                    <form method="POST" action="{{ route('tenant.performance.pips.checkins.store', $plan->id) }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.input name="checkin_date" type="date" :label="$p('checkin_date')" :value="today()->toDateString()" required />
                        <x-ui.textarea name="notes" :label="$p('notes')" rows="3" required />
                        <button class="btn-secondary">{{ $p('add_checkin') }}</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            @if ($canManage)
                <form method="POST" action="{{ route('tenant.performance.pips.update', $plan->id) }}" class="card space-y-3 p-6" novalidate>@csrf @method('PUT')
                    <x-ui.select name="status" :label="$p('status')" :options="__('performance.pip.statuses')" :value="$plan->status" />
                    <x-ui.input name="end_date" type="date" :label="$p('end_date')" :value="$plan->end_date->toDateString()" required />
                    <x-ui.textarea name="outcome" :label="$p('outcome')" :value="$plan->outcome" rows="3" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="shared_with_employee" value="1" @checked($plan->shared_with_employee) class="accent-[var(--brand-primary)]"> {{ $p('share') }}</label>
                    <button class="btn-primary w-full">{{ __('common.save') }}</button>
                    <p class="text-xs text-ink-subtle">{{ $p('disclaimer') }}</p>
                </form>
            @endif
            <section class="card space-y-2 p-6 text-sm">
                @if ($plan->employee_acknowledged_at)
                    <p class="text-success">{{ $p('acknowledged_on', ['date' => $plan->employee_acknowledged_at->toFormattedDateString()]) }}</p>
                    @if ($plan->employee_comments)<p class="whitespace-pre-line text-ink-muted">{{ $plan->employee_comments }}</p>@endif
                @endif
                @if ($isSubject)
                    <form method="POST" action="{{ route('tenant.performance.pips.acknowledge', $plan->id) }}" class="space-y-3" novalidate>@csrf
                        <x-ui.textarea name="employee_comments" :label="$p('your_comments')" :value="$plan->employee_comments" rows="3" />
                        <button class="btn-primary w-full">{{ $p('acknowledge') }}</button>
                    </form>
                @endif
            </section>
        </aside>
    </div>
</x-layouts.tenant>
