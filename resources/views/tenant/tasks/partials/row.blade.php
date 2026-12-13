@php
    $prio = ['low' => 'text-ink-subtle', 'medium' => 'text-ink-muted', 'high' => 'text-warning', 'urgent' => 'text-danger'][$task->priority] ?? '';
@endphp
<a href="{{ route('tenant.tasks.show', $task) }}" class="card flex items-center justify-between gap-3 p-4 transition hover:border-brand">
    <div class="min-w-0">
        <p class="truncate font-medium {{ $task->status === 'done' ? 'text-ink-subtle line-through' : '' }}">{{ $task->title }}</p>
        <p class="text-xs text-ink-subtle">
            {{ collect([$task->project ? $task->project->code : null, $task->assignee?->display_name ?? __('tasks.unassigned'), $task->due_on ? __('performance.due', ['date' => $task->due_on->toFormattedDateString()]) : null])->filter()->implode(' · ') }}
            @if ($task->isOverdue())<span class="font-medium text-danger">· {{ __('tasks.overdue') }}</span>@endif
        </p>
    </div>
    <span class="flex shrink-0 items-center gap-2 text-xs">
        <span class="{{ $prio }}">{{ __('tasks.priorities.'.$task->priority) }}</span>
        <span class="badge bg-surface-sunken text-ink-muted">{{ __('tasks.statuses.'.$task->status) }}</span>
    </span>
</a>
