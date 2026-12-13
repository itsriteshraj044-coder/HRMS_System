<x-layouts.tenant :title="__('recruitment.title')">
    <x-ui.page-header :title="__('recruitment.title')" :subtitle="__('recruitment.subtitle')">
        <x-slot:actions>
            <a href="{{ route('tenant.careers.index') }}" class="btn-secondary" target="_blank" rel="noopener"><i data-lucide="external-link" class="size-4"></i>{{ __('recruitment.career_page') }}</a>
            <a href="{{ route('tenant.recruitment.candidates') }}" class="btn-secondary">{{ __('recruitment.candidates') }}</a>
            @can('recruitment.manage')<a href="{{ route('tenant.recruitment.settings') }}" class="btn-secondary">{{ __('prejoin.settings') }}</a>@endcan
            @can('recruitment.requisition')
                <a href="{{ route('tenant.recruitment.requisitions') }}" class="btn-secondary">{{ __('recruitment.requisitions.title') }}</a>
            @endcan
            @can('recruitment.manage')
                <a href="{{ route('tenant.recruitment.openings.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('recruitment.new') }}</a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($pendingRequisitions > 0)
        <a href="{{ route('tenant.recruitment.requisitions') }}" class="card block border-warning/40 bg-warning/5 p-4 text-sm">{{ __('recruitment.pending_requisitions', ['count' => $pendingRequisitions]) }}</a>
    @endif

    <nav class="flex gap-2" aria-label="{{ __('recruitment.requisitions.status') }}">
        <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('recruitment.all') }}</a>
        @foreach (['open', 'draft', 'closed'] as $s)
            <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ __('recruitment.statuses.'.$s) }}</a>
        @endforeach
    </nav>

    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="table-head">
                <tr><th class="px-4 py-3 text-start">{{ __('recruitment.fields.title') }}</th><th class="px-4 py-3 text-start">{{ __('recruitment.fields.department') }}</th>
                    <th class="px-4 py-3 text-end">{{ __('recruitment.active') }}</th><th class="px-4 py-3 text-end">{{ __('recruitment.applications') }}</th><th class="px-4 py-3 text-start">{{ __('recruitment.requisitions.status') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($openings as $o)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('tenant.recruitment.openings.show', $o) }}" class="font-medium text-brand hover:underline">{{ $o->title }}</a>
                            <p class="text-xs text-ink-subtle">{{ collect([$o->location ?: $o->branch?->name, __('employees.types.'.$o->employment_type)])->filter()->implode(' · ') }}</p></td>
                        <td class="px-4 py-3">{{ $o->department?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $o->active_count }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $o->applications_count }}</td>
                        <td class="px-4 py-3">@include('partials.claim-status', ['status' => $o->status, 'label' => __('recruitment.statuses.'.$o->status)])</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('recruitment.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $openings->links() }}
</x-layouts.tenant>
