@php $hours = round($loggedMinutes / 60, 1); @endphp
<x-layouts.tenant :title="$project->name">
    <x-ui.page-header :title="$project->code.' — '.$project->name"
        :subtitle="collect([$project->client, $project->manager ? __('projects.manager').': '.$project->manager->display_name : null, $project->budget_hours ? __('projects.logged_of_budget', ['hours' => $hours, 'budget' => $project->budget_hours]) : __('projects.logged', ['hours' => $hours])])->filter()->implode(' · ')">
        <x-slot:actions>
            @include('partials.claim-status', ['status' => $project->status === 'active' ? 'open' : $project->status, 'label' => __('projects.statuses.'.$project->status)])
            @if ($canManage)<a href="{{ route('tenant.projects.edit', $project) }}" class="btn-secondary">{{ __('projects.edit') }}</a>@endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($project->budget_hours && $hours > $project->budget_hours)
        <p class="card border-danger/40 bg-danger/5 p-4 text-sm text-danger">{{ __('projects.logged_of_budget', ['hours' => $hours, 'budget' => $project->budget_hours]) }}</p>
    @endif

    <section aria-labelledby="board-h">
        <h2 id="board-h" class="sr-only">{{ __('projects.board') }}</h2>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach (\App\Models\Task::STATUSES as $s)
                @php $items = $byStatus->get($s, collect()); @endphp
                <div>
                    <h3 class="mb-2 flex items-center justify-between text-sm font-semibold"><span>{{ __('tasks.statuses.'.$s) }}</span><span class="badge bg-surface-sunken text-ink-muted">{{ $items->count() }}</span></h3>
                    <ul class="space-y-2">
                        @forelse ($items as $t)
                            <li class="card p-3 text-sm">
                                <a href="{{ route('tenant.tasks.show', $t) }}" class="font-medium hover:text-brand {{ $s === 'done' ? 'text-ink-subtle line-through' : '' }}">{{ $t->title }}</a>
                                <p class="mt-1 text-xs text-ink-subtle">{{ $t->assignee?->display_name ?? __('tasks.unassigned') }}
                                    @if ($t->due_on) · <span class="{{ $t->isOverdue() ? 'text-danger' : '' }}">{{ $t->due_on->format('d M') }}</span>@endif
                                    @if ($t->subtasks_count) · {{ $t->subtasks_count }} ↳@endif
                                    · {{ __('tasks.priorities.'.$t->priority) }}</p>
                            </li>
                        @empty
                            <li class="rounded-lg border border-dashed border-line p-3 text-center text-xs text-ink-subtle">—</li>
                        @endforelse
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        @if ($canAddTask && $project->status === 'active')
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('projects.add_task') }}</h2>
                <form method="POST" action="{{ route('tenant.tasks.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                    <div class="sm:col-span-2"><x-ui.input name="title" :label="__('tasks.task_title')" required /></div>
                    <x-ui.select name="assignee_employee_id" :label="__('tasks.assignee')" :options="$assignees" :placeholder="__('tasks.unassigned')" />
                    <x-ui.select name="priority" :label="__('tasks.priority')" :options="__('tasks.priorities')" value="medium" />
                    <x-ui.input name="due_on" type="date" :label="__('tasks.due_on')" />
                    <x-ui.input name="estimate_hours" inputmode="decimal" :label="__('tasks.estimate')" />
                    <div class="sm:col-span-2"><button class="btn-primary">{{ __('projects.add_task') }}</button></div>
                </form>
            </section>
        @endif

        <section class="card p-6" aria-labelledby="mem-h">
            <h2 id="mem-h" class="font-semibold">{{ __('projects.members') }}</h2>
            @if ($project->members->isEmpty())<p class="mt-2 text-sm text-ink-subtle">{{ __('projects.open_to_all') }}</p>@endif
            <ul class="mt-3 divide-y divide-line">
                @foreach ($project->members as $m)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <span class="flex items-center gap-2 text-sm">@include('partials.employee-avatar', ['employee' => $m, 'size' => 'size-7']) {{ $m->display_name }}</span>
                        @if ($canManage)
                            <form method="POST" action="{{ route('tenant.projects.members.destroy', [$project, $m->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('projects.remove') }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($canManage)
                <form method="POST" action="{{ route('tenant.projects.members.store', $project) }}" class="mt-3 space-y-2" novalidate>@csrf
                    <label for="mem-add" class="label">{{ __('projects.add_members') }}</label>
                    <select id="mem-add" name="employee_ids[]" multiple size="5" class="field">
                        @foreach ($employees as $id => $name)@unless ($project->members->contains('id', $id))<option value="{{ $id }}">{{ $name }}</option>@endunless @endforeach
                    </select>
                    <button class="btn-secondary">{{ __('projects.add_members') }}</button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.tenant>
