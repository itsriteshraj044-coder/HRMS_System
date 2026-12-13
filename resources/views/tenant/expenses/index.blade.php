<x-layouts.tenant :title="__('expenses.index_title')">
    <x-ui.page-header :title="__('expenses.index_title')">
        @can('expenses.manage')<x-slot:actions><a href="{{ route('tenant.expenses.categories') }}" class="btn-secondary">{{ __('expenses.categories.title') }}</a></x-slot:actions>
        @endcan
    </x-ui.page-header>
    <form method="GET" class="flex gap-2">
        <label for="status" class="sr-only">{{ __('expenses.status') }}</label>
        <select id="status" name="status" class="field sm:w-56"><option value="">{{ __('expenses.all') }}</option>
            @foreach (['submitted', 'approved', 'reimbursed', 'rejected', 'cancelled', 'draft'] as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('expenses.statuses.'.$s) }}</option>@endforeach
        </select>
        <button class="btn-secondary">{{ __('common.filter') }}</button>
    </form>
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('expenses.employee') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('expenses.title_field') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('expenses.total') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('expenses.status') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($claims as $c)
                        <tr>
                            <td class="px-4 py-3">{{ $c->employee->display_name }}</td>
                            <td class="px-4 py-3">{{ $c->title }} <span class="block text-xs text-ink-subtle">{{ $c->submitted_at?->toDateString() }}</span></td>
                            <td class="px-4 py-3 text-end tabular-nums">{{ money($c->total_minor, $c->currency) }}</td>
                            <td class="px-4 py-3">@include('partials.claim-status', ['status' => $c->status, 'label' => __('expenses.statuses.'.$c->status)])</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-ink-subtle">{{ __('expenses.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $claims->links() }}
</x-layouts.tenant>
