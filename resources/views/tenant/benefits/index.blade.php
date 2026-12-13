@php $canManage = auth()->user()->can('benefits.manage'); $mineIds = $mine->where('status', 'enrolled')->pluck('benefit_plan_id'); @endphp
<x-layouts.tenant :title="__('benefits.title')">
    <x-ui.page-header :title="__('benefits.title')" :subtitle="__('benefits.subtitle')" />

    @if ($me)
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('benefits.my') }}</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                @forelse ($mine as $en)
                    <li class="flex items-center justify-between gap-2 py-2">
                        <span>{{ $en->plan?->name }} <span class="text-xs text-ink-subtle">{{ $en->start_date->toDateString() }}{{ $en->end_date ? ' – '.$en->end_date->toDateString() : '' }}</span></span>
                        @if ($en->status === 'enrolled')
                            <form method="POST" action="{{ route('tenant.benefits.end', $en->id) }}" class="flex gap-2">@csrf
                                <input type="date" name="end_date" value="{{ now()->toDateString() }}" class="field py-1 text-xs" aria-label="{{ __('benefits.end_date') }}">
                                <button class="text-xs text-danger hover:underline">{{ __('benefits.end') }}</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-ink-subtle">{{ __('benefits.none_mine') }}</li>
                @endforelse
            </ul>
        </section>
    @endif

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($plans as $p)
            <article class="card flex flex-col p-5 {{ $p->is_active ? '' : 'opacity-60' }}">
                <p class="text-xs text-ink-subtle">{{ __('benefits.categories.'.$p->category) }}</p>
                <h2 class="font-semibold">{{ $p->name }}</h2>
                @if ($p->description)<p class="mt-1 text-sm text-ink-muted">{{ $p->description }}</p>@endif
                <p class="mt-3 text-sm">{{ __('benefits.employee_contribution') }}: {{ money($p->employee_contribution_minor, $p->currency) }}</p>
                <p class="text-sm">{{ __('benefits.employer_contribution') }}: {{ money($p->employer_contribution_minor, $p->currency) }}</p>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('benefits.members', ['count' => $p->enrolled_count]) }}</p>
                <div class="mt-auto flex flex-wrap items-center gap-3 pt-4">
                    @if ($me && $p->is_active && $p->self_enroll && ! $mineIds->contains($p->id))
                        @can('benefits.enroll')
                            <form method="POST" action="{{ route('tenant.benefits.enroll', $p->id) }}">@csrf<input type="hidden" name="start_date" value="{{ now()->toDateString() }}"><button class="btn-primary px-3 py-1.5 text-xs">{{ __('benefits.enroll') }}</button></form>
                        @endcan
                    @endif
                    @if ($canManage)
                        <form method="POST" action="{{ route('tenant.benefits.plans.toggle', $p->id) }}">@csrf<button class="text-xs text-brand hover:underline">{{ $p->is_active ? __('common.deactivate') : __('common.activate') }}</button></form>
                    @endif
                </div>
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle md:col-span-2 xl:col-span-3">{{ __('benefits.empty') }}</p>
        @endforelse
    </div>

    @if ($canManage)
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('benefits.add') }}</h2>
                <form method="POST" action="{{ route('tenant.benefits.plans.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                    <x-ui.input name="name" :label="__('benefits.name')" required />
                    <x-ui.select name="category" :label="__('benefits.category')" :options="collect(\App\Models\BenefitPlan::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('benefits.categories.'.$c)])->all()" />
                    <x-ui.input name="currency" maxlength="3" :label="__('benefits.currency')" :value="$currency" required />
                    <x-ui.input name="employee_contribution" inputmode="decimal" :label="__('benefits.employee_contribution')" />
                    <x-ui.input name="employer_contribution" inputmode="decimal" :label="__('benefits.employer_contribution')" />
                    <x-ui.textarea name="description" :label="__('benefits.description')" rows="2" class="sm:col-span-2" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="self_enroll" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('benefits.self_enroll') }}</label>
                    <div class="sm:col-span-2"><button class="btn-primary">{{ __('common.add') }}</button></div>
                </form>
            </section>
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('benefits.enroll_employee') }}</h2>
                @if ($plans->where('is_active', true)->isNotEmpty())
                    <form method="POST" action="{{ route('tenant.benefits.enroll-employee') }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.select name="plan_id" :label="__('benefits.plans')" :options="$plans->where('is_active', true)->pluck('name', 'id')->all()" />
                        <x-ui.select name="employee_id" :label="__('benefits.employee')" :options="$employees->all()" />
                        <x-ui.input name="start_date" type="date" :label="__('benefits.start_date')" :value="now()->toDateString()" required />
                        <button class="btn-primary w-full">{{ __('benefits.enroll') }}</button>
                    </form>
                @endif
                <h3 class="mt-6 text-sm font-semibold">{{ __('benefits.active_enrollments') }}</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ($enrollments as $en)<li>{{ $en->employee?->display_name }} — {{ $en->plan?->name }} <span class="text-xs text-ink-subtle">{{ $en->start_date->toDateString() }}</span></li>@endforeach
                </ul>
            </section>
        </div>
    @endif
</x-layouts.tenant>
