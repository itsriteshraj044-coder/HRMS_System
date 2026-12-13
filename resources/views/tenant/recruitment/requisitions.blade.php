<x-layouts.tenant :title="__('recruitment.requisitions.title')">
    <x-ui.page-header :title="__('recruitment.requisitions.title')">
        <x-slot:actions>
            @can('recruitment.view')<a href="{{ route('tenant.recruitment.index') }}" class="btn-secondary">{{ __('recruitment.title') }}</a>@endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($requisitions as $r)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $r->title }} · {{ __('recruitment.requisitions.openings') }}: {{ $r->openings }} · {{ __('employees.types.'.$r->employment_type) }}</p>
                        @include('partials.claim-status', ['status' => $r->status, 'label' => __('recruitment.requisitions.statuses.'.$r->status)])
                    </div>
                    <p class="mt-1 text-xs text-ink-subtle">{{ collect([$r->department?->name, __('recruitment.requisitions.requested_by').': '.($r->requestedBy?->name ?? '—'), $r->created_at->toDateString()])->filter()->implode(' · ') }}</p>
                    @if ($r->justification)<p class="mt-2 whitespace-pre-line text-sm text-ink-muted">{{ $r->justification }}</p>@endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($r->status === 'pending')
                            @can('recruitment.approve')
                                @if ($r->requested_by_user_id !== auth()->id())
                                    <form method="POST" action="{{ route('tenant.recruitment.requisitions.decide', $r->id) }}" class="flex gap-2">@csrf
                                        <button name="decision" value="approve" class="btn-primary px-3 py-1.5 text-xs">{{ __('recruitment.requisitions.approve') }}</button>
                                        <button name="decision" value="reject" class="btn-secondary px-3 py-1.5 text-xs">{{ __('recruitment.requisitions.reject') }}</button>
                                    </form>
                                @endif
                            @endcan
                        @elseif ($r->status === 'approved')
                            @can('recruitment.manage')
                                <a href="{{ route('tenant.recruitment.openings.create', ['requisition' => $r->id]) }}" class="btn-secondary px-3 py-1.5 text-xs">{{ __('recruitment.requisitions.create_opening') }}</a>
                            @endcan
                        @endif
                    </div>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('recruitment.requisitions.empty') }}</p>
            @endforelse
            {{ $requisitions->links() }}
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('recruitment.requisitions.new') }}</h2>
            <form method="POST" action="{{ route('tenant.recruitment.requisitions.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="title" :label="__('recruitment.fields.title')" required />
                <x-ui.input name="openings" type="number" min="1" value="1" :label="__('recruitment.requisitions.openings')" required />
                <x-ui.select name="department_id" :label="__('recruitment.fields.department')" :options="$departments" placeholder="—" />
                <x-ui.select name="designation_id" :label="__('recruitment.fields.designation')" :options="$designations" placeholder="—" />
                <x-ui.select name="branch_id" :label="__('recruitment.fields.branch')" :options="$branches" placeholder="—" />
                <x-ui.select name="employment_type" :label="__('recruitment.fields.employment_type')" :options="__('employees.types')" value="full_time" required />
                <x-ui.textarea name="justification" :label="__('recruitment.requisitions.justification')" rows="4" required />
                <button class="btn-primary w-full">{{ __('recruitment.requisitions.new') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
