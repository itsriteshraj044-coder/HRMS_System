<x-layouts.tenant :title="$task->title">
    <x-ui.page-header :title="$task->title" :subtitle="collect([$task->project?->name, __('tasks.created_by', ['name' => $task->createdBy?->name ?? '—'])])->filter()->implode(' · ')">
        <x-slot:actions>
            @if ($task->project)<a href="{{ route('tenant.projects.show', $task->project) }}" class="btn-secondary">{{ __('projects.board') }}</a>@endif
            @if ($task->parent)<a href="{{ route('tenant.tasks.show', $task->parent) }}" class="btn-secondary">{{ __('tasks.parent') }}: {{ $task->parent->title }}</a>@endif
            <span class="badge bg-surface-sunken text-ink-muted">{{ __('tasks.statuses.'.$task->status) }}</span>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <dl class="grid gap-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-ink-muted">{{ __('tasks.assignee') }}</dt><dd class="font-medium">{{ $task->assignee?->display_name ?? __('tasks.unassigned') }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('tasks.priority') }}</dt><dd>{{ __('tasks.priorities.'.$task->priority) }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('tasks.due_on') }}</dt><dd class="{{ $task->isOverdue() ? 'font-medium text-danger' : '' }}">{{ $task->due_on?->toFormattedDateString() ?? '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('tasks.estimate') }}</dt><dd>{{ $task->estimate_minutes ? round($task->estimate_minutes / 60, 2) : '—' }}</dd></div>
                </dl>
                @if ($task->description)<div class="mt-4 whitespace-pre-line border-t border-line pt-4 text-sm">{{ $task->description }}</div>@endif
                @if ($canStatus)
                    <form method="POST" action="{{ route('tenant.tasks.status', $task) }}" class="mt-4 flex flex-wrap gap-2">@csrf
                        @foreach (__('tasks.statuses') as $k => $label)
                            @if ($k !== $task->status)<button name="status" value="{{ $k }}" class="btn-secondary px-3 py-1.5 text-xs">{{ __('tasks.move_to') }}: {{ $label }}</button>@endif
                        @endforeach
                    </form>
                @endif
            </section>

            <section class="card p-6" aria-labelledby="sub-h">
                <h2 id="sub-h" class="font-semibold">{{ __('tasks.subtasks') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($task->subtasks as $s)
                        <li class="flex items-center justify-between py-2">
                            <a href="{{ route('tenant.tasks.show', $s) }}" class="{{ $s->status === 'done' ? 'text-ink-subtle line-through' : 'text-brand hover:underline' }}">{{ $s->title }}</a>
                            <span class="text-xs text-ink-subtle">{{ $s->assignee?->display_name ?? __('tasks.unassigned') }} · {{ __('tasks.statuses.'.$s->status) }}</span>
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">—</li>
                    @endforelse
                </ul>
                @if ($canStatus && ! $task->parent_task_id)
                    <form method="POST" action="{{ route('tenant.tasks.store') }}" class="mt-3 flex gap-2" novalidate>@csrf
                        <input type="hidden" name="parent_task_id" value="{{ $task->id }}"><input type="hidden" name="priority" value="medium">
                        @if ($task->assignee_employee_id)<input type="hidden" name="assignee_employee_id" value="{{ $task->assignee_employee_id }}">@endif
                        <label for="sub-title" class="sr-only">{{ __('tasks.add_subtask') }}</label>
                        <input id="sub-title" name="title" class="field" placeholder="{{ __('tasks.add_subtask') }}">
                        <button class="btn-secondary">{{ __('tasks.add_subtask') }}</button>
                    </form>
                @endif
            </section>

            <section class="card p-6" aria-labelledby="com-h">
                <h2 id="com-h" class="font-semibold">{{ __('tasks.comments') }}</h2>
                <ul class="mt-3 space-y-3 text-sm">
                    @foreach ($task->comments as $c)
                        <li class="rounded-lg bg-surface-sunken p-3">
                            <p class="whitespace-pre-line">{{ $c->body }}</p>
                            <p class="mt-1 text-xs text-ink-subtle">{{ $c->user?->name ?? '—' }} · {{ $c->created_at->diffForHumans() }}</p>
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('tenant.tasks.comment', $task) }}" class="mt-3 space-y-2" novalidate>@csrf
                    <x-ui.textarea name="body" :label="__('tasks.comment')" rows="3" required />
                    <button class="btn-secondary">{{ __('tasks.add_comment') }}</button>
                </form>
            </section>
        </div>

        @if ($canEdit)
            <section class="card h-fit p-6">
                <form method="POST" action="{{ route('tenant.tasks.update', $task) }}" class="space-y-3" novalidate>@csrf @method('PUT')
                    <x-ui.input name="title" :label="__('tasks.task_title')" :value="$task->title" required />
                    <x-ui.textarea name="description" :label="__('tasks.description')" :value="$task->description" rows="4" />
                    <x-ui.select name="assignee_employee_id" :label="__('tasks.assignee')" :options="$assignable" :value="$task->assignee_employee_id" :placeholder="__('tasks.unassigned')" />
                    <x-ui.select name="priority" :label="__('tasks.priority')" :options="__('tasks.priorities')" :value="$task->priority" />
                    <x-ui.input name="due_on" type="date" :label="__('tasks.due_on')" :value="$task->due_on?->toDateString()" />
                    <x-ui.input name="estimate_hours" inputmode="decimal" :label="__('tasks.estimate')" :value="$task->estimate_minutes ? round($task->estimate_minutes / 60, 2) : null" />
                    <button class="btn-primary w-full">{{ __('common.save') }}</button>
                </form>
                <form method="POST" action="{{ route('tenant.tasks.destroy', $task) }}" class="mt-3">@csrf @method('DELETE')
                    <button class="w-full text-sm text-danger hover:underline">{{ __('tasks.delete') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
