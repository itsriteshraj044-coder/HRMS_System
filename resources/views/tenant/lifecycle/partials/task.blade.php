@php $done = $task->completed_at !== null; @endphp
<li class="flex items-start justify-between gap-3 py-3">
    <div class="min-w-0">
        <p class="text-sm font-medium {{ $done ? 'text-ink-subtle line-through' : '' }}">{{ $task->title }}</p>
        <p class="text-xs text-ink-subtle">
            {{ collect([$context ?? null, __('lifecycle.assignees.'.$task->assignee), $task->due_date ? __('lifecycle.due', ['date' => $task->due_date->toFormattedDateString()]) : null])->filter()->implode(' · ') }}
            @if ($task->due_date && ! $done && $task->due_date->isPast())<span class="text-danger">●</span>@endif
        </p>
        @if ($task->description)<p class="mt-1 text-xs text-ink-muted">{{ $task->description }}</p>@endif
        @if ($done)<p class="mt-1 text-xs text-ink-subtle">{{ __('lifecycle.done') }} {{ $task->completed_at->toDateString() }}{{ $task->completedBy ? ' · '.$task->completedBy->name : '' }}{{ $task->notes ? ' — '.$task->notes : '' }}</p>@endif
    </div>
    @if ($canToggle)
        <form method="POST" action="{{ route('tenant.lifecycle.tasks.toggle', $task->id) }}" class="shrink-0">@csrf
            <button class="btn-secondary px-3 py-1.5 text-xs">{{ $done ? __('lifecycle.reopen') : __('lifecycle.mark_done') }}</button>
        </form>
    @endif
</li>
