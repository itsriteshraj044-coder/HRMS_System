<x-layouts.tenant :title="__('tasks.title')">
    <x-ui.page-header :title="__('tasks.title')" />

    <nav class="flex flex-wrap gap-2">
        @foreach (__('tasks.views') as $k => $label)
            <a href="?view={{ $k }}" class="btn-secondary px-3 py-1.5 text-xs {{ $view === $k ? 'border-brand text-brand' : '' }}" @if ($view === $k) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
        <span class="mx-2 border-s border-line"></span>
        <a href="?view={{ $view }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('tasks.open') }}</a>
        @foreach (__('tasks.statuses') as $k => $label)
            <a href="?view={{ $view }}&status={{ $k }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $k ? 'border-brand text-brand' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-2 lg:col-span-2">
            @forelse ($tasks as $t)
                @include('tenant.tasks.partials.row', ['task' => $t])
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('tasks.none') }}</p>
            @endforelse
            {{ $tasks->links() }}
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('tasks.new') }}</h2>
            <form method="POST" action="{{ route('tenant.tasks.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="title" :label="__('tasks.task_title')" required />
                <x-ui.textarea name="description" :label="__('tasks.description')" rows="3" />
                @if ($projects)
                    <x-ui.select name="project_id" :label="__('tasks.project')" :options="$projects" :placeholder="__('tasks.no_project')" />
                @endif
                <x-ui.select name="assignee_employee_id" :label="__('tasks.assignee')" :options="$assignable" :value="$me?->id" :placeholder="__('tasks.unassigned')" />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.select name="priority" :label="__('tasks.priority')" :options="__('tasks.priorities')" value="medium" />
                    <x-ui.input name="due_on" type="date" :label="__('tasks.due_on')" />
                </div>
                <x-ui.input name="estimate_hours" inputmode="decimal" :label="__('tasks.estimate')" />
                <button class="btn-primary w-full">{{ __('tasks.new') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
