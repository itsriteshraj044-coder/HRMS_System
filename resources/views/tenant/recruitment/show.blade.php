<x-layouts.tenant :title="$opening->title">
    <x-ui.page-header :title="$opening->title" :subtitle="collect([$opening->department?->name, $opening->location ?: $opening->branch?->name, __('employees.types.'.$opening->employment_type), __('recruitment.fields.openings').': '.$opening->openings])->filter()->implode(' · ')">
        <x-slot:actions>
            @include('partials.claim-status', ['status' => $opening->status, 'label' => __('recruitment.statuses.'.$opening->status)])
            @if ($opening->status === 'open' && $opening->is_public)
                <a href="{{ route('tenant.careers.show', $opening->slug) }}" class="btn-secondary" target="_blank" rel="noopener"><i data-lucide="external-link" class="size-4"></i>{{ __('recruitment.career_page') }}</a>
            @endif
            @can('recruitment.manage')
                <a href="{{ route('tenant.recruitment.openings.edit', $opening) }}" class="btn-secondary">{{ __('recruitment.edit') }}</a>
                <form method="POST" action="{{ route('tenant.recruitment.openings.status', $opening) }}" class="flex gap-2">@csrf
                    @if ($opening->status === 'draft')
                        <button name="status" value="open" class="btn-primary">{{ __('recruitment.publish') }}</button>
                    @elseif ($opening->status === 'open')
                        <button name="status" value="closed" class="btn-secondary">{{ __('recruitment.close') }}</button>
                        <button name="status" value="draft" class="btn-secondary">{{ __('recruitment.unpublish') }}</button>
                    @else
                        <button name="status" value="open" class="btn-secondary">{{ __('recruitment.reopen') }}</button>
                    @endif
                </form>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="pipe-h">
        <h2 id="pipe-h" class="sr-only">{{ __('recruitment.pipeline') }}</h2>
        <div class="flex gap-4 overflow-x-auto pb-2">
            @foreach (\App\Models\JobApplication::STAGES as $stage)
                @php $items = $byStage->get($stage, collect()); @endphp
                <div class="w-64 shrink-0">
                    <h3 class="mb-2 flex items-center justify-between text-sm font-semibold">
                        <span>{{ __('recruitment.stages.'.$stage) }}</span><span class="badge bg-surface-sunken text-ink-muted">{{ $items->count() }}</span>
                    </h3>
                    <ul class="space-y-2">
                        @forelse ($items as $a)
                            <li>
                                <a href="{{ route('tenant.recruitment.applications.show', $a) }}" class="card block p-3 text-sm transition hover:border-brand">
                                    <span class="font-medium">{{ $a->candidate->fullName() }}</span>
                                    <span class="block truncate text-xs text-ink-subtle">{{ $a->candidate->email }}</span>
                                    <span class="mt-1 flex items-center justify-between text-xs text-ink-muted">
                                        <span>{{ __('recruitment.sources.'.$a->candidate->source) }}</span>
                                        @if ($a->rating)<span aria-label="{{ __('recruitment.rating') }} {{ $a->rating }}/5">{{ str_repeat('★', $a->rating) }}</span>@endif
                                    </span>
                                </a>
                            </li>
                        @empty
                            <li class="rounded-lg border border-dashed border-line p-3 text-center text-xs text-ink-subtle">{{ __('recruitment.no_candidates') }}</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    <details class="card p-6">
        <summary class="cursor-pointer font-semibold">{{ __('recruitment.fields.description') }}</summary>
        <div class="mt-3 whitespace-pre-line text-sm">{{ $opening->description }}</div>
        @if ($opening->requirements)<div class="mt-3 whitespace-pre-line border-t border-line pt-3 text-sm">{{ $opening->requirements }}</div>@endif
    </details>
</x-layouts.tenant>
