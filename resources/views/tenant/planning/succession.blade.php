@php $tone = ['high' => 'text-danger', 'medium' => 'text-warning', 'low' => 'text-ink-muted']; @endphp
<x-layouts.tenant :title="__('planning.succession')">
    <x-ui.page-header :title="__('planning.succession')" :subtitle="__('planning.succession_help')" />
    @if ($uncovered)<p class="card border-warning/40 bg-warning/5 p-4 text-sm">{{ __('planning.uncovered', ['count' => $uncovered]) }}</p>@endif

    <div class="grid gap-6 {{ $manage ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-4 {{ $manage ? 'lg:col-span-2' : '' }}">
            @forelse ($plans as $p)
                <article class="card p-5" x-data="{ edit: false }">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 class="font-semibold">{{ $p->role_title }}</h2>
                            <p class="text-xs text-ink-subtle">{{ collect([$p->designation?->name, $p->incumbent?->display_name ?? __('planning.vacant')])->filter()->implode(' · ') }}</p>
                        </div>
                        <p class="text-xs">{{ __('planning.fields.risk_of_loss') }}: <span class="font-medium {{ $tone[$p->risk_of_loss] }}">{{ __('planning.levels.'.$p->risk_of_loss) }}</span> · {{ __('planning.fields.impact') }}: <span class="font-medium {{ $tone[$p->impact] }}">{{ __('planning.levels.'.$p->impact) }}</span></p>
                    </div>
                    @if ($p->notes)<p class="mt-2 text-sm text-ink-muted">{{ $p->notes }}</p>@endif
                    <h3 class="mt-3 text-sm font-medium">{{ __('planning.successors') }}</h3>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        @forelse ($p->successors->sortBy(fn ($s) => array_search($s->readiness, \App\Models\Successor::READINESS, true)) as $s)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span class="flex items-center gap-2">@include('partials.employee-avatar', ['employee' => $s->employee, 'size' => 'size-7']) {{ $s->employee->display_name }}
                                    @if (isset($ratings[$s->employee_id]))<span class="text-xs text-ink-subtle">· {{ __('planning.last_rating', ['r' => $ratings[$s->employee_id]]) }}</span>@endif</span>
                                <span class="flex items-center gap-2"><span class="badge {{ $s->readiness === 'ready_now' ? 'bg-success/10 text-success' : 'bg-surface-sunken text-ink-muted' }}">{{ __('planning.readiness.'.$s->readiness) }}</span>
                                    @if ($manage)<form method="POST" action="{{ route('tenant.succession.successors.destroy', [$p->id, $s->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('planning.remove') }}</button></form>@endif</span>
                                @if ($s->development_notes)<p class="w-full text-xs text-ink-muted">{{ $s->development_notes }}</p>@endif
                            </li>
                        @empty
                            <li class="py-2 text-ink-subtle">{{ __('planning.no_successors') }}</li>
                        @endforelse
                    </ul>
                    @if ($manage)
                        <form method="POST" action="{{ route('tenant.succession.successors.store', $p->id) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                            <select name="employee_id" class="field sm:col-span-2" aria-label="{{ __('planning.fields.employee') }}">@foreach ($employees as $id => $n)@if ($id !== $p->incumbent_employee_id)<option value="{{ $id }}">{{ $n }}</option>@endif @endforeach</select>
                            <select name="readiness" class="field" aria-label="{{ __('planning.fields.readiness') }}">@foreach (__('planning.readiness') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <button class="btn-secondary">{{ __('planning.add_successor') }}</button>
                            <input name="development_notes" placeholder="{{ __('planning.fields.development_notes') }}" class="field sm:col-span-4" aria-label="{{ __('planning.fields.development_notes') }}">
                        </form>
                        <div class="mt-3 flex gap-3 text-sm">
                            <button type="button" class="text-brand hover:underline" x-on:click="edit = !edit">{{ __('goals.edit') }}</button>
                            <form method="POST" action="{{ route('tenant.succession.destroy', $p->id) }}">@csrf @method('DELETE')<button class="text-danger hover:underline">{{ __('planning.delete_plan') }}</button></form>
                        </div>
                        <form method="POST" action="{{ route('tenant.succession.update', $p->id) }}" class="mt-3 space-y-3 border-t border-line pt-3" x-show="edit" x-cloak novalidate>@csrf @method('PUT')
                            @include('tenant.planning.partials.plan-fields', ['plan' => $p])
                            <button class="btn-primary">{{ __('common.save') }}</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('planning.none') }}</p>
            @endforelse
        </div>
        @if ($manage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('planning.new_plan') }}</h2>
                <form method="POST" action="{{ route('tenant.succession.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.planning.partials.plan-fields', ['plan' => null])
                    <button class="btn-primary w-full">{{ __('planning.new_plan') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
