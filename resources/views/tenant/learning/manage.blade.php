<x-layouts.tenant :title="$course->title">
    <x-ui.page-header :title="$course->title" :subtitle="__('learning.course_statuses.'.$course->status)">
        <x-slot:actions>
            <a href="{{ route('tenant.learning.courses') }}" class="btn-secondary">{{ __('learning.manage') }}</a>
            <a href="{{ route('tenant.learning.show', $course) }}" class="btn-secondary">{{ __('performance.view') }}</a>
            <a href="{{ route('tenant.learning.courses.edit', $course) }}" class="btn-secondary">{{ __('learning.edit') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            <nav class="flex flex-wrap gap-2">
                <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('learning.all') }}</a>
                @foreach (['assigned', 'in_progress', 'completed', 'overdue'] as $s)
                    <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('learning.statuses.'.$s) }}</a>
                @endforeach
            </nav>
            <div class="card overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th class="px-4 py-3 text-start">{{ __('learning.employee') }}</th><th class="px-4 py-3 text-start">{{ __('learning.progress') }}</th>
                        <th class="px-4 py-3 text-start">{{ __('learning.due_on') }}</th><th class="px-4 py-3 text-end">{{ __('learning.record_completion') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($assignments as $a)
                            <tr>
                                <td class="px-4 py-3"><p class="font-medium">{{ $a->employee->display_name }}</p><p class="text-xs text-ink-subtle">{{ $a->employee->department?->name }}</p></td>
                                <td class="px-4 py-3">{{ __('learning.statuses.'.($a->isOverdue() ? 'overdue' : $a->status)) }} · {{ $a->progress }}%
                                    @if ($a->score !== null) · {{ __('learning.score') }} {{ $a->score }}@endif</td>
                                <td class="px-4 py-3">{{ $a->due_on?->toFormattedDateString() ?? '—' }}</td>
                                <td class="px-4 py-3 text-end">
                                    @if ($a->status !== 'completed')
                                        <form method="POST" action="{{ route('tenant.learning.assignments.complete', $a->id) }}" class="inline-flex gap-1">@csrf
                                            <input name="score" type="number" min="0" max="100" placeholder="{{ __('learning.score') }}" class="field w-20 py-1 text-xs" aria-label="{{ __('learning.score') }}">
                                            <button class="btn-secondary px-2 py-1 text-xs">{{ __('learning.record_completion') }}</button>
                                        </form>
                                    @else
                                        <span class="text-xs text-ink-subtle">{{ $a->completed_at?->toFormattedDateString() }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-ink-subtle">{{ __('learning.nothing_assigned') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $assignments->links() }}
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('learning.assign') }}</h2>
            @if ($course->status !== 'published')
                <p class="mt-3 text-sm text-ink-subtle">{{ __('learning.errors.not_published') }}</p>
            @else
                <form method="POST" action="{{ route('tenant.learning.courses.assign', $course) }}" class="mt-4 space-y-3" novalidate>@csrf
                    <div>
                        <label for="as-emp" class="label">{{ __('learning.assign_employees') }}</label>
                        <select id="as-emp" name="employee_ids[]" multiple size="8" class="field">@foreach ($employees as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                        @error('employee_ids')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.select name="department_id" :label="__('learning.assign_department')" :options="$departments" placeholder="—" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="everyone" value="1" class="accent-[var(--brand-primary)]"> {{ __('learning.assign_everyone') }}</label>
                    <x-ui.input name="due_on" type="date" :label="__('learning.due_on')" />
                    <button class="btn-primary w-full">{{ __('learning.assign') }}</button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.tenant>
