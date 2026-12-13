@php $current = $asset->currentAssignment; @endphp
<x-layouts.tenant :title="$asset->tag.' — '.$asset->name">
    <x-ui.page-header :title="$asset->tag.' — '.$asset->name" :subtitle="collect([$asset->category, $asset->brand, $asset->model, $asset->serial_number])->filter()->implode(' · ')">
        <x-slot:actions>
            <a href="{{ route('tenant.assets.index') }}" class="btn-secondary">{{ __('assets.title') }}</a>
            <span class="badge bg-surface-sunken text-ink-muted">{{ __('assets.statuses.'.$asset->status) }}</span>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-muted">{{ __('assets.fields.condition') }}</dt><dd>{{ __('assets.conditions.'.$asset->condition) }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('assets.fields.branch') }}</dt><dd>{{ $asset->branch?->name ?? '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('assets.fields.purchased_on') }}</dt><dd>{{ $asset->purchased_on?->toFormattedDateString() ?? '—' }}</dd></div>
                    @if ($manage)<div><dt class="text-ink-muted">{{ __('assets.fields.cost') }}</dt><dd>{{ $asset->cost_minor !== null ? money($asset->cost_minor, $asset->currency) : '—' }}</dd></div>@endif
                    <div><dt class="text-ink-muted">{{ __('assets.fields.warranty_until') }}</dt><dd class="{{ $asset->warranty_until?->isPast() ? 'text-danger' : '' }}">{{ $asset->warranty_until?->toFormattedDateString() ?? '—' }}{{ $asset->warranty_until?->isPast() ? ' · '.__('assets.warranty_expired') : '' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('assets.holder') }}</dt><dd class="font-medium">{{ $current?->employee?->display_name ?? '—' }}</dd></div>
                </dl>
                @if ($asset->notes)<p class="mt-4 whitespace-pre-line border-t border-line pt-4 text-sm text-ink-muted">{{ $asset->notes }}</p>@endif
            </section>

            <section class="card p-6" aria-labelledby="hist-h">
                <h2 id="hist-h" class="font-semibold">{{ __('assets.history') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($asset->assignments as $h)
                        <li class="py-2">
                            <span class="font-medium">{{ $h->employee?->display_name ?? '—' }}</span>
                            <span class="text-ink-muted">· {{ $h->assigned_on->toFormattedDateString() }} → {{ $h->returned_on?->toFormattedDateString() ?? '…' }}</span>
                            @if ($h->condition_in)<span class="text-xs text-ink-subtle">· {{ __('assets.condition_in') }}: {{ __('assets.conditions.'.$h->condition_in) }}</span>@endif
                            @if ($h->acknowledged)<span class="text-xs text-success">· {{ __('assets.confirmed') }}</span>@endif
                            @if ($h->notes)<p class="whitespace-pre-line text-xs text-ink-subtle">{{ $h->notes }}</p>@endif
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">—</li>
                    @endforelse
                </ul>
            </section>
        </div>

        @if ($manage)
            <div class="space-y-6">
                @if ($asset->status === 'available')
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('assets.assign') }}</h2>
                        <form method="POST" action="{{ route('tenant.assets.assign', $asset) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-ui.select name="employee_id" :label="__('assets.assign_to')" :options="$employees" required />
                            <x-ui.input name="assigned_on" type="date" :label="__('assets.assigned_on')" :value="today()->toDateString()" required />
                            <x-ui.input name="expected_return_on" type="date" :label="__('assets.expected_return')" />
                            <x-ui.textarea name="notes" :label="__('assets.fields.notes')" rows="2" />
                            <button class="btn-primary w-full">{{ __('assets.assign') }}</button>
                        </form>
                    </section>
                @elseif ($asset->status === 'assigned')
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('assets.return') }}</h2>
                        <form method="POST" action="{{ route('tenant.assets.return', $asset) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-ui.input name="returned_on" type="date" :label="__('assets.returned_on')" :value="today()->toDateString()" required />
                            <x-ui.select name="condition" :label="__('assets.condition_in')" :options="__('assets.conditions')" :value="$asset->condition" />
                            <x-ui.textarea name="notes" :label="__('assets.fields.notes')" rows="2" />
                            <button class="btn-primary w-full">{{ __('assets.return') }}</button>
                        </form>
                    </section>
                @endif
                <section class="card p-6">
                    <form method="POST" action="{{ route('tenant.assets.update', $asset) }}" class="space-y-3" novalidate>@csrf @method('PUT')
                        @include('tenant.assets.partials.fields', ['asset' => $asset])
                        <button class="btn-secondary w-full">{{ __('common.save') }}</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
</x-layouts.tenant>
