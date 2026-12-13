<x-layouts.tenant :title="__('leave.index_title')">
    <x-ui.page-header :title="__('leave.index_title')" :subtitle="__('leave.index_subtitle')" />

    <form method="GET" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-6" role="search">
        <label for="q" class="sr-only">{{ __('leave.search') }}</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('leave.search') }}" class="field lg:col-span-2">
        <label for="status" class="sr-only">{{ __('leave.status') }}</label>
        <select id="status" name="status" class="field"><option value="">{{ __('leave.all_statuses') }}</option>
            @foreach (['pending', 'approved', 'rejected', 'cancelled'] as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('leave.statuses.'.$s) }}</option>@endforeach
        </select>
        <label for="type" class="sr-only">{{ __('leave.type') }}</label>
        <select id="type" name="type" class="field"><option value="">{{ __('leave.all_types') }}</option>
            @foreach ($types as $id => $name)<option value="{{ $id }}" @selected(($filters['type'] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select>
        <label for="from" class="sr-only">{{ __('leave.from') }}</label>
        <input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="field">
        <div class="flex gap-2">
            <label for="to" class="sr-only">{{ __('leave.to') }}</label>
            <input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="field">
            <button class="btn-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden {{ $employees->isNotEmpty() ? 'lg:col-span-2' : 'lg:col-span-3' }}">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.employee') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.type') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.from') }} – {{ __('leave.to') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('leave.days') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.status') }}</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($requests as $r)
                            <tr>
                                <td class="px-4 py-3"><span class="flex items-center gap-2">@include('partials.employee-avatar', ['employee' => $r->employee, 'size' => 'size-7']) {{ $r->employee->display_name }}</span></td>
                                <td class="px-4 py-3"><span class="inline-block size-2 rounded-full" style="background: {{ $r->leaveType->color }}"></span> {{ $r->leaveType->name }}</td>
                                <td class="px-4 py-3">{{ $r->start_date->format('d M') }} – {{ $r->end_date->format('d M Y') }}</td>
                                <td class="px-4 py-3 text-end tabular-nums">{{ $r->days }}</td>
                                <td class="px-4 py-3">@include('partials.leave-status', ['status' => $r->status])</td>
                                <td class="px-4 py-3 text-end">
                                    @if (in_array($r->status, ['pending', 'approved'], true) && auth()->user()->can('leave.manage'))
                                        <form method="POST" action="{{ route('tenant.leave.cancel', $r) }}">@csrf<button class="text-xs text-danger hover:underline">{{ __('leave.cancel') }}</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-ink-subtle">{{ __('leave.no_requests') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if ($employees->isNotEmpty())
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('leave.apply_for') }}</h2>
                <div class="mt-4">@include('partials.leave-form', ['types' => $activeTypes, 'employees' => $employees])</div>
            </section>
        @endif
    </div>
    {{ $requests->links() }}
</x-layouts.tenant>
