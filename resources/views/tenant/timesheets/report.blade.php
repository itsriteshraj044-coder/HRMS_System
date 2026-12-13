@php $h = fn ($m) => number_format($m / 60, 2); @endphp
<x-layouts.tenant :title="__('timesheets.report')">
    <x-ui.page-header :title="__('timesheets.report')" :subtitle="__('timesheets.report_help')">
        <x-slot:actions>
            <a href="?{{ http_build_query(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'project' => $projectId, 'format' => 'csv']) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('timesheets.export') }}</a>
        </x-slot:actions>
    </x-ui.page-header>
    <form method="GET" class="card flex flex-wrap items-end gap-3 p-4">
        <div><label for="from" class="label">{{ __('timesheets.from') }}</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="field"></div>
        <div><label for="to" class="label">{{ __('timesheets.to') }}</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="field"></div>
        <div class="w-64"><x-ui.select name="project" :label="__('timesheets.project')" :options="$projectOptions" :value="$projectId" :placeholder="__('timesheets.all_projects')" /></div>
        <button class="btn-secondary">{{ __('timesheets.apply') }}</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="table-head"><tr>
                <th class="px-4 py-3 text-start">{{ __('timesheets.employee') }}</th><th class="px-4 py-3 text-start">{{ __('timesheets.project') }}</th>
                <th class="px-4 py-3 text-end">{{ __('timesheets.hours') }}</th><th class="px-4 py-3 text-end">{{ __('timesheets.billable') }}</th><th class="px-4 py-3 text-end">{{ __('timesheets.approved_hours') }}</th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($rows as $r)
                    <tr>
                        <td class="px-4 py-3">{{ $employees[$r->employee_id] ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $r->project_id && isset($projects[$r->project_id]) ? $projects[$r->project_id]->code.' — '.$projects[$r->project_id]->name : __('timesheets.no_project') }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $h($r->minutes) }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $h($r->billable) }}</td>
                        <td class="px-4 py-3 text-end tabular-nums">{{ $h($r->approved) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('timesheets.no_data') }}</td></tr>
                @endforelse
            </tbody>
            @if ($rows->isNotEmpty())
                <tfoot><tr class="border-t border-line font-semibold">
                    <td class="px-4 py-3" colspan="2">{{ __('timesheets.total') }}</td>
                    <td class="px-4 py-3 text-end tabular-nums">{{ $h($rows->sum('minutes')) }}</td>
                    <td class="px-4 py-3 text-end tabular-nums">{{ $h($rows->sum('billable')) }}</td>
                    <td class="px-4 py-3 text-end tabular-nums">{{ $h($rows->sum('approved')) }}</td>
                </tr></tfoot>
            @endif
        </table>
    </div>
</x-layouts.tenant>
