<x-layouts.tenant :title="__('learning.manage')">
    <x-ui.page-header :title="__('learning.manage')">
        <x-slot:actions>
            <a href="{{ route('tenant.learning.index') }}" class="btn-secondary">{{ __('learning.title') }}</a>
            <a href="{{ route('tenant.learning.courses.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('learning.new') }}</a>
        </x-slot:actions>
    </x-ui.page-header>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                <th class="px-4 py-3 text-start">{{ __('learning.fields.title') }}</th><th class="px-4 py-3 text-start">{{ __('learning.fields.category') }}</th>
                <th class="px-4 py-3 text-start">{{ __('learning.fields.status') }}</th><th class="px-4 py-3 text-end">{{ __('learning.assignments') }}</th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($courses as $c)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('tenant.learning.courses.manage', $c) }}" class="font-medium text-brand hover:underline">{{ $c->title }}</a>
                            @if ($c->is_mandatory)<span class="badge ms-1 bg-warning/10 text-warning">{{ __('learning.mandatory') }}</span>@endif</td>
                        <td class="px-4 py-3">{{ $c->category ?: '—' }}</td>
                        <td class="px-4 py-3">@include('partials.claim-status', ['status' => $c->status === 'published' ? 'open' : $c->status, 'label' => __('learning.course_statuses.'.$c->status)])</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ __('learning.completion', ['done' => $c->completed_count, 'total' => $c->assignments_count]) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-10 text-center text-ink-subtle">{{ __('learning.none') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $courses->links() }}
</x-layouts.tenant>
