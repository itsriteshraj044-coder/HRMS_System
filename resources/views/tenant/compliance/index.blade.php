<x-layouts.tenant :title="__('compliance.title')">
    <x-ui.page-header :title="__('compliance.title')" />
    <p class="card p-4 text-sm text-ink-muted">{{ __('compliance.disclaimer') }}</p>

    <div class="grid gap-6 {{ $manage ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-6 {{ $manage ? 'lg:col-span-2' : '' }}">
            @foreach (['overdue', 'due_soon', 'upcoming'] as $state)
                @php $list = $byState->get($state, collect()); @endphp
                @if ($list->isNotEmpty())
                    <section aria-labelledby="st-{{ $state }}">
                        <h2 id="st-{{ $state }}" class="mb-2 font-semibold {{ $state === 'overdue' ? 'text-danger' : ($state === 'due_soon' ? 'text-warning' : '') }}">{{ __('compliance.states.'.$state) }} ({{ $list->count() }})</h2>
                        <ul class="space-y-2">
                            @foreach ($list as $i)
                                <li>
                                    <a href="{{ route('tenant.compliance.show', $i->id) }}" class="card flex flex-wrap items-center justify-between gap-3 p-4 transition hover:border-brand">
                                        <span><span class="font-medium">{{ $i->title }}</span>
                                            <span class="block text-xs text-ink-subtle">{{ __('compliance.categories.'.$i->category) }} · {{ __('compliance.frequencies.'.$i->frequency) }}{{ $i->owner ? ' · '.__('compliance.owner_label', ['name' => $i->owner->name]) : '' }}</span></span>
                                        <span class="text-sm tabular-nums {{ $state === 'overdue' ? 'text-danger' : '' }}">{{ __('compliance.due', ['date' => $i->due_on->toFormattedDateString()]) }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
            @if ($items->isEmpty())<p class="card p-10 text-center text-sm text-ink-subtle">{{ __('compliance.none') }}</p>@endif

            <section class="card p-6" aria-labelledby="pol-h">
                <h2 id="pol-h" class="font-semibold">{{ __('compliance.policies') }}</h2>
                <p class="text-xs text-ink-subtle">{{ __('compliance.policies_help') }}</p>
                <ul class="mt-3 space-y-3 text-sm">
                    @forelse ($policies as $p)
                        @php $pct = $p['total'] ? (int) round($p['acks'] * 100 / $p['total']) : 0; @endphp
                        <li>
                            <div class="flex justify-between gap-2"><a href="{{ route('tenant.documents.show', $p['doc']) }}" class="text-brand hover:underline">{{ $p['doc']->title }}</a><span class="text-ink-muted">{{ __('compliance.ack_rate', ['acks' => $p['acks'], 'total' => $p['total']]) }}</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ $pct }}%"></div></div>
                        </li>
                    @empty
                        <li class="text-ink-subtle">{{ __('compliance.no_policies') }}</li>
                    @endforelse
                </ul>
            </section>

            @if ($inactive->isNotEmpty())
                <details class="card p-6"><summary class="cursor-pointer font-semibold">{{ __('compliance.inactive') }} ({{ $inactive->count() }})</summary>
                    <ul class="mt-3 space-y-1 text-sm">@foreach ($inactive as $i)<li><a href="{{ route('tenant.compliance.show', $i->id) }}" class="text-brand hover:underline">{{ $i->title }}</a> <span class="text-ink-subtle">· {{ $i->last_completed_on?->toFormattedDateString() }}</span></li>@endforeach</ul>
                </details>
            @endif
        </div>

        @if ($manage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('compliance.new') }}</h2>
                <form method="POST" action="{{ route('tenant.compliance.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.compliance.partials.fields', ['item' => null])
                    <button class="btn-primary w-full">{{ __('compliance.new') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
