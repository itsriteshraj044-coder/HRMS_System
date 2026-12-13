@php $p = fn ($k) => __('performance.pip.'.$k); @endphp
<x-layouts.tenant :title="$p('title')">
    <x-ui.page-header :title="$p('title')">
        <x-slot:actions><a href="{{ route('tenant.performance.index') }}" class="btn-secondary">{{ __('performance.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    @if ($mine->isNotEmpty())
        <section class="card p-6">
            <h2 class="font-semibold">{{ $p('mine') }}</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                @foreach ($mine as $plan)
                    <li class="flex justify-between py-2"><a href="{{ route('tenant.performance.pips.show', $plan->id) }}" class="font-medium text-brand hover:underline">{{ $plan->title }}</a>
                        <span class="text-ink-muted">{{ $p('statuses.'.$plan->status) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($employees)
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="card overflow-x-auto lg:col-span-2">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th class="px-4 py-3 text-start">{{ $p('employee') }}</th><th class="px-4 py-3 text-start">{{ $p('plan_title') }}</th>
                        <th class="px-4 py-3 text-start">{{ $p('end_date') }}</th><th class="px-4 py-3 text-start">{{ $p('status') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($plans as $plan)
                            <tr>
                                <td class="px-4 py-3">{{ $plan->employee->display_name }}</td>
                                <td class="px-4 py-3"><a href="{{ route('tenant.performance.pips.show', $plan->id) }}" class="font-medium text-brand hover:underline">{{ $plan->title }}</a></td>
                                <td class="px-4 py-3">{{ $plan->end_date->toFormattedDateString() }}</td>
                                <td class="px-4 py-3">{{ $p('statuses.'.$plan->status) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-ink-subtle">{{ $p('none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ $p('new') }}</h2>
                <form method="POST" action="{{ route('tenant.performance.pips.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.select name="employee_id" :label="$p('employee')" :options="$employees" placeholder="—" required />
                    <x-ui.input name="title" :label="$p('plan_title')" required />
                    <x-ui.textarea name="reason" :label="$p('reason')" rows="4" required />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input name="start_date" type="date" :label="$p('start_date')" :value="today()->toDateString()" required />
                        <x-ui.input name="end_date" type="date" :label="$p('end_date')" :value="today()->addDays(60)->toDateString()" required />
                    </div>
                    <button class="btn-primary w-full">{{ $p('new') }}</button>
                </form>
                <p class="mt-3 text-xs text-ink-subtle">{{ $p('disclaimer') }}</p>
            </section>
        </div>
        {{ $plans->links() }}
    @elseif ($mine->isEmpty())
        <p class="card p-10 text-center text-sm text-ink-subtle">{{ $p('none') }}</p>
    @endif
</x-layouts.tenant>
