<x-layouts.tenant :title="__('timesheets.approvals')">
    <x-ui.page-header :title="__('timesheets.approvals')" />
    <div class="space-y-3">
        @forelse ($sheets as $s)
            @php $byProject = $s->entries->groupBy(fn ($e) => $e->project ? $e->project->code.' — '.$e->project->name : __('timesheets.no_project')); @endphp
            <article class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        @include('partials.employee-avatar', ['employee' => $s->employee])
                        <div>
                            <p class="font-medium">{{ $s->employee->display_name }}</p>
                            <p class="text-xs text-ink-subtle">{{ __('timesheets.week_of', ['date' => $s->week_start->toFormattedDateString()]) }}</p>
                        </div>
                    </div>
                    <p class="text-sm"><span class="font-semibold tabular-nums">{{ \App\Services\Work\TimesheetService::formatMinutes($s->total_minutes) }}</span>
                        <span class="text-ink-muted">· {{ __('timesheets.billable') }} {{ \App\Services\Work\TimesheetService::formatMinutes($s->billable_minutes) }}</span></p>
                </div>
                <ul class="mt-3 space-y-1 text-sm text-ink-muted">
                    @foreach ($byProject as $label => $entries)
                        <li class="flex justify-between"><span>{{ $label }}</span><span class="tabular-nums">{{ \App\Services\Work\TimesheetService::formatMinutes($entries->sum('minutes')) }}</span></li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('tenant.timesheets.decide', $s->id) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                    <input name="note" placeholder="{{ __('timesheets.note') }}" class="field sm:col-span-2" aria-label="{{ __('timesheets.note') }}">
                    <button name="decision" value="approve" class="btn-primary">{{ __('timesheets.approve') }}</button>
                    <button name="decision" value="reject" class="btn-secondary">{{ __('timesheets.reject') }}</button>
                </form>
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('timesheets.no_approvals') }}</p>
        @endforelse
    </div>
    {{ $sheets->links() }}
</x-layouts.tenant>
