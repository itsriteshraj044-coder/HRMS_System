@inject('checklistService', 'App\Services\Talent\ChecklistService')
@php
    $total = $checklist->tasks->count();
    $done = $checklist->tasks->whereNotNull('completed_at')->count();
@endphp
<x-layouts.tenant :title="$checklist->name">
    <x-ui.page-header :title="$checklist->employee->display_name.' — '.$checklist->name" :subtitle="__('lifecycle.types.'.$checklist->type).' · '.$checklist->reference_date->toFormattedDateString().' · '.__('lifecycle.progress', ['done' => $done, 'total' => $total])">
        <x-slot:actions>
            <a href="{{ route('tenant.lifecycle.'.$checklist->type) }}" class="btn-secondary">{{ __('lifecycle.checklists_title', ['type' => __('lifecycle.types.'.$checklist->type)]) }}</a>
            @if ($checklist->type === 'offboarding')
                @can('offboarding.view')<a href="{{ route('tenant.lifecycle.exit', $checklist->employee) }}" class="btn-secondary">{{ __('lifecycle.exit') }}</a>@endcan
            @endif
            @include('partials.claim-status', ['status' => $checklist->status === 'completed' ? 'approved' : 'pending', 'label' => __('lifecycle.statuses.'.$checklist->status)])
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($checklist->tasks->sortBy([['sort_order', 'asc'], ['id', 'asc']]) as $t)
                    @php $t->setRelation('checklist', $checklist); @endphp
                    @include('tenant.lifecycle.partials.task', ['task' => $t, 'canToggle' => $checklistService->canComplete($t, auth()->user())])
                @empty
                    <li class="py-3 text-sm text-ink-subtle">{{ __('lifecycle.no_tasks') }}</li>
                @endforelse
            </ul>
        </section>

        @can($checklist->type.'.manage')
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('lifecycle.add_task') }}</h2>
                <form method="POST" action="{{ route('tenant.lifecycle.checklist.task', $checklist->id) }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="title" :label="__('lifecycle.item_title')" required />
                    <x-ui.select name="assignee" :label="__('lifecycle.assignee')" :options="__('lifecycle.assignees')" value="hr" />
                    <x-ui.input name="due_date" type="date" :label="__('lifecycle.due', ['date' => ''])" />
                    <button class="btn-primary w-full">{{ __('lifecycle.add_task') }}</button>
                </form>
            </section>
        @endcan
    </div>
</x-layouts.tenant>
