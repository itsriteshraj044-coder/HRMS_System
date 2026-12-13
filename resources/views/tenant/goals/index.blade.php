@php
    $isMine = $subject && $me && $subject->id === $me->id;
    $title = $isMine || ! $subject ? __('goals.mine') : __('goals.for', ['name' => $subject->display_name]);
    $activeWeight = $goals->whereNotIn('status', ['cancelled'])->sum('weight');
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<x-layouts.tenant :title="$title">
    <x-ui.page-header :title="$title" />

    @if ($team)
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div class="w-72">
                <label for="emp" class="label">{{ __('goals.view_for') }}</label>
                <select id="emp" name="employee" class="field" x-data x-on:change="$el.form.submit()">
                    <option value="">{{ __('goals.myself') }}</option>
                    @foreach ($team as $id => $name)<option value="{{ $id }}" @selected($subject && ! $isMine && $subject->id === $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <noscript><button class="btn-secondary">{{ __('common.filter') }}</button></noscript>
        </form>
    @endif

    @if (! $subject)
        <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('goals.none') }}</p>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <section class="card p-5">
                    <div class="flex items-center justify-between text-sm"><span class="font-medium">{{ __('goals.overall') }}</span><span class="text-lg font-semibold tabular-nums">{{ $overall }}%</span></div>
                    <div class="mt-2 h-2 rounded-full bg-surface-sunken" role="progressbar" aria-valuenow="{{ $overall }}" aria-valuemin="0" aria-valuemax="100"><div class="h-2 rounded-full bg-brand" style="width: {{ $overall }}%"></div></div>
                    @if ($activeWeight > 0 && $activeWeight !== 100)<p class="mt-2 text-xs text-warning">{{ __('goals.weights_warning', ['total' => $activeWeight]) }}</p>@endif
                </section>

                @forelse ($goals as $g)
                    @php $p = $g->progress(); @endphp
                    <article class="card p-5" x-data="{ edit: false }">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <h2 class="font-medium {{ $g->status === 'cancelled' ? 'text-ink-subtle line-through' : '' }}">{{ $g->title }}</h2>
                                <p class="text-xs text-ink-subtle">
                                    {{ collect([$g->metric, $g->weight ? __('goals.weight').': '.$g->weight : null, $g->due_on ? __('performance.due', ['date' => $g->due_on->toFormattedDateString()]) : null, $g->cycle?->name, $g->parent ? '↑ '.$g->parent->title : null])->filter()->implode(' · ') }}
                                </p>
                            </div>
                            @include('partials.claim-status', ['status' => match ($g->status) { 'completed' => 'approved', 'at_risk', 'behind' => 'rejected', 'cancelled' => 'cancelled_grey', default => 'pending' }, 'label' => __('goals.statuses.'.$g->status)])
                        </div>
                        @if ($g->description)<p class="mt-2 whitespace-pre-line text-sm text-ink-muted">{{ $g->description }}</p>@endif
                        <div class="mt-3 flex items-center gap-3">
                            <div class="h-2 flex-1 rounded-full bg-surface-sunken"><div class="h-2 rounded-full bg-brand" style="width: {{ $p }}%"></div></div>
                            <span class="text-sm tabular-nums">{{ $num($g->current_value) }} / {{ $num($g->target_value) }} ({{ $p }}%)</span>
                        </div>

                        @if ($g->checkIns->isNotEmpty())
                            <details class="mt-3 text-sm">
                                <summary class="cursor-pointer text-ink-muted">{{ __('goals.history') }}</summary>
                                <ul class="mt-2 space-y-1">
                                    @foreach ($g->checkIns as $ci)
                                        <li class="text-xs text-ink-muted">{{ $ci->created_at?->toFormattedDateString() }} · {{ $num($ci->value) }} · {{ __('goals.statuses.'.$ci->status) }}{{ $ci->user ? ' · '.$ci->user->name : '' }}{{ $ci->note ? ' — '.$ci->note : '' }}</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif

                        @if ($canManage && ! in_array($g->status, ['completed', 'cancelled'], true))
                            <form method="POST" action="{{ route('tenant.goals.check-in', $g->id) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                                <input name="value" inputmode="decimal" value="{{ $num($g->current_value) }}" class="field" aria-label="{{ __('goals.new_value') }}" title="{{ __('goals.new_value') }}">
                                <select name="status" class="field" aria-label="{{ __('goals.status') }}">
                                    @foreach (['on_track', 'at_risk', 'behind'] as $s)<option value="{{ $s }}" @selected($g->status === $s)>{{ __('goals.statuses.'.$s) }}</option>@endforeach
                                </select>
                                <input name="note" placeholder="{{ __('goals.note') }}" class="field" aria-label="{{ __('goals.note') }}">
                                <button class="btn-secondary">{{ __('goals.check_in') }}</button>
                            </form>
                        @endif
                        @if ($canManage)
                            <div class="mt-3 flex gap-3 text-sm">
                                <button type="button" class="text-brand hover:underline" x-on:click="edit = !edit">{{ __('goals.edit') }}</button>
                                <form method="POST" action="{{ route('tenant.goals.destroy', $g->id) }}">@csrf @method('DELETE')<button class="text-danger hover:underline">{{ __('common.delete') }}</button></form>
                            </div>
                            <form method="POST" action="{{ route('tenant.goals.update', $g->id) }}" class="mt-3 grid gap-3 border-t border-line pt-3 sm:grid-cols-2" x-show="edit" x-cloak novalidate>@csrf @method('PUT')
                                @include('tenant.goals.partials.fields', ['goal' => $g])
                                <x-ui.select name="status" :label="__('goals.status')" :options="__('goals.statuses')" :value="$g->status" />
                                <div class="sm:col-span-2"><button class="btn-primary">{{ __('common.save') }}</button></div>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('goals.none') }}</p>
                @endforelse
            </div>

            @if ($canManage)
                <section class="card h-fit p-6">
                    <h2 class="font-semibold">{{ __('goals.new') }}</h2>
                    <form method="POST" action="{{ route('tenant.goals.store') }}" class="mt-4 grid gap-3" novalidate>@csrf
                        <input type="hidden" name="employee_id" value="{{ $subject->id }}">
                        @include('tenant.goals.partials.fields', ['goal' => null])
                        <button class="btn-primary w-full">{{ __('goals.new') }}</button>
                    </form>
                </section>
            @endif
        </div>
    @endif
</x-layouts.tenant>
