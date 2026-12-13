<x-layouts.tenant :title="__('surveys.results').' — '.$survey->title">
    <x-ui.page-header :title="__('surveys.results').' — '.$survey->title" :subtitle="__('surveys.responses', ['count' => $total])">
        <x-slot:actions><a href="{{ route('tenant.surveys.edit', $survey) }}" class="btn-secondary">{{ __('surveys.edit') }}</a></x-slot:actions>
    </x-ui.page-header>

    @if ($hidden)
        <p class="card p-10 text-center text-sm text-ink-muted">{{ __('surveys.hidden', ['min' => $min]) }}</p>
    @else
        @foreach ($survey->questions as $i => $q)
            @php $r = $results[$q->id] ?? null; @endphp
            <section class="card p-6">
                <h2 class="font-medium">{{ $i + 1 }}. {{ $q->label }}</h2>
                <p class="text-xs text-ink-subtle">{{ __('surveys.types.'.$q->type) }} · {{ __('surveys.answers_count', ['n' => $r['n'] ?? 0]) }}</p>
                @if ($r && $r['n'] > 0)
                    @if ($q->type === 'rating')
                        <p class="mt-2 text-lg font-semibold">{{ __('surveys.average', ['avg' => number_format($r['avg'], 2)]) }}</p>
                        @php $max = max(1, max($r['dist'])); @endphp
                        <dl class="mt-2 space-y-1 text-sm">
                            @foreach ($r['dist'] as $k => $c)
                                <div class="grid grid-cols-[2rem_1fr_3rem] items-center gap-2"><dt>{{ $k }}</dt><dd class="h-3 rounded bg-surface-sunken"><div class="h-3 rounded bg-brand" style="width: {{ (int) round($c * 100 / $max) }}%"></div></dd><dd class="text-end tabular-nums">{{ $c }}</dd></div>
                            @endforeach
                        </dl>
                    @elseif ($q->type === 'nps')
                        <p class="mt-2 text-lg font-semibold">{{ __('surveys.enps', ['score' => $r['score'], 'p' => $r['promoters'], 'pa' => $r['passives'], 'd' => $r['detractors']]) }}</p>
                    @elseif (in_array($q->type, ['single', 'multiple'], true))
                        @php $max = max(1, max($r['counts'] ?: [0])); @endphp
                        <dl class="mt-2 space-y-1 text-sm">
                            @foreach ($r['counts'] as $opt => $c)
                                <div class="grid grid-cols-[minmax(6rem,14rem)_1fr_3rem] items-center gap-2"><dt class="truncate">{{ $opt }}</dt><dd class="h-3 rounded bg-surface-sunken"><div class="h-3 rounded bg-brand" style="width: {{ (int) round($c * 100 / $max) }}%"></div></dd><dd class="text-end tabular-nums">{{ $c }}</dd></div>
                            @endforeach
                        </dl>
                    @else
                        <ul class="mt-3 max-h-96 space-y-2 overflow-y-auto text-sm">
                            @foreach ($r['texts'] as $t)<li class="rounded-lg bg-surface-sunken p-3 whitespace-pre-line">{{ $t }}</li>@endforeach
                        </ul>
                    @endif
                @endif
            </section>
        @endforeach
    @endif
</x-layouts.tenant>
