<x-layouts.tenant :title="__('disciplinary.title')">
    <x-ui.page-header :title="__('disciplinary.title')" />

    @if ($mine->isNotEmpty())
        <section class="card p-6" aria-labelledby="mine-h">
            <h2 id="mine-h" class="font-semibold">{{ __('disciplinary.mine') }}</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                @foreach ($mine as $c)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <a href="{{ route('tenant.disciplinary.show', $c) }}" class="text-brand hover:underline">{{ $c->number }} — {{ $c->title }}</a>
                        <span class="text-xs text-ink-subtle">{{ __('disciplinary.types.'.$c->type) }} · {{ $c->employee_acknowledged_at ? __('disciplinary.acknowledged') : __('disciplinary.acknowledge') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 {{ $employees ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-3 {{ $employees ? 'lg:col-span-2' : '' }}">
            <nav class="flex flex-wrap gap-2">
                <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('disciplinary.all') }}</a>
                @foreach (\App\Models\DisciplinaryCase::STATUSES as $s)<a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('disciplinary.statuses.'.$s) }}</a>@endforeach
            </nav>
            <div class="card overflow-x-auto">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @forelse ($cases as $c)
                            <tr>
                                <td class="px-4 py-3"><a href="{{ route('tenant.disciplinary.show', $c) }}" class="font-medium text-brand hover:underline">{{ $c->number }} — {{ $c->title }}</a>
                                    <p class="text-xs text-ink-subtle">{{ $c->employee->display_name }} · {{ __('disciplinary.types.'.$c->type) }} · {{ $c->incident_date->toFormattedDateString() }}</p></td>
                                <td class="px-4 py-3 text-xs text-ink-muted">{{ $c->shared_with_employee ? __('disciplinary.shared') : __('disciplinary.not_shared') }}</td>
                                <td class="px-4 py-3 text-end"><span class="badge bg-surface-sunken text-ink-muted">{{ __('disciplinary.statuses.'.$c->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td class="px-4 py-10 text-center text-ink-subtle">{{ __('disciplinary.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $cases->links() }}
        </div>

        @if ($employees)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('disciplinary.new') }}</h2>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('disciplinary.disclaimer') }}</p>
                <form method="POST" action="{{ route('tenant.disciplinary.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.select name="employee_id" :label="__('disciplinary.fields.employee')" :options="$employees" required />
                    <x-ui.select name="type" :label="__('disciplinary.fields.type')" :options="__('disciplinary.types')" />
                    <x-ui.input name="incident_date" type="date" :label="__('disciplinary.fields.incident_date')" required />
                    <x-ui.input name="title" :label="__('disciplinary.fields.title')" required />
                    <x-ui.textarea name="description" :label="__('disciplinary.fields.description')" rows="5" required />
                    <button class="btn-primary w-full">{{ __('disciplinary.new') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
