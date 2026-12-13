<x-layouts.tenant :title="$workflow->name">
    <x-ui.page-header :title="$workflow->name">
        <x-slot:actions><a href="{{ route('tenant.workflows.index') }}" class="btn-secondary">{{ __('workflows.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6" aria-labelledby="st-h">
                <h2 id="st-h" class="font-semibold">{{ __('workflows.steps') }}</h2>
                <ol class="mt-3 space-y-2">
                    @forelse ($steps as $s)
                        <li class="flex items-center justify-between gap-3 rounded-lg border border-line p-3 text-sm">
                            <span><span class="badge me-2 bg-brand/10 text-brand">{{ $s->position }}</span><span class="font-medium">{{ $s->name }}</span>
                                <span class="text-ink-subtle">· {{ __('workflows.approver_types.'.$s->approver_type) }}{{ $s->approver_type === 'role' ? ': '.($roles[$s->approver_role_key] ?? $s->approver_role_key) : '' }}{{ $s->approver_type === 'user' ? ': '.($s->approverUser?->name ?? '—') : '' }}</span>
                                @if ($steps->where('position', $s->position)->count() > 1)<span class="badge ms-1 bg-info/10 text-info">{{ __('workflows.parallel_badge') }}</span>@endif
                                @if ($s->condition)<span class="block text-xs text-ink-subtle">{{ __('workflows.only_if', ['field' => __('workflows.fields.'.$s->condition['field']) === 'workflows.fields.'.$s->condition['field'] ? $s->condition['field'] : __('workflows.fields.'.$s->condition['field']), 'op' => __('workflows.operators.'.$s->condition['operator']), 'value' => $s->condition['value']]) }}</span>@endif
                                @if ($s->escalate_after_hours)<span class="block text-xs text-ink-subtle">{{ __('workflows.escalates', ['hours' => $s->escalate_after_hours, 'to' => $s->escalate_to_role_key ? ($roles[$s->escalate_to_role_key] ?? $s->escalate_to_role_key) : __('workflows.admins')]) }}</span>@endif
                            </span>
                            <form method="POST" action="{{ route('tenant.workflows.steps.destroy', [$workflow->id, $s->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('workflows.remove') }}</button></form>
                        </li>
                    @empty
                        <li class="text-sm text-ink-subtle">{{ __('workflows.no_steps') }}</li>
                    @endforelse
                </ol>
                <p class="mt-3 text-xs text-ink-subtle">{{ __('workflows.fallback_help') }}</p>
                <form method="POST" action="{{ route('tenant.workflows.steps.store', $workflow->id) }}" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2" x-data="{ type: 'manager' }" novalidate>@csrf
                    <x-ui.input name="name" :label="__('workflows.step_name')" required />
                    <div>
                        <label for="at" class="label">{{ __('workflows.approver_type') }}</label>
                        <select id="at" name="approver_type" x-model="type" class="field">@foreach (__('workflows.approver_types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </div>
                    <div x-show="type === 'role'" x-cloak><x-ui.select name="approver_role_key" :label="__('workflows.role')" :options="$roles" placeholder="—" /></div>
                    <div x-show="type === 'user'" x-cloak><x-ui.select name="approver_user_id" :label="__('workflows.user')" :options="$users" placeholder="—" /></div>
                    @if ($steps->isNotEmpty())
                        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="parallel" value="1" class="accent-[var(--brand-primary)]"> {{ __('workflows.parallel') }}</label>
                    @endif
                    <fieldset class="grid gap-3 rounded-lg border border-line p-3 sm:col-span-2 sm:grid-cols-3">
                        <legend class="px-1 text-xs text-ink-muted">{{ __('workflows.condition') }}</legend>
                        <div>
                            <label for="cf" class="label">{{ __('workflows.condition_field') }}</label>
                            <input id="cf" name="condition_field" list="cf-list" class="field" placeholder="amount">
                            <datalist id="cf-list">@foreach (__('workflows.fields') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</datalist>
                        </div>
                        <x-ui.select name="condition_operator" :label="__('workflows.condition_operator')" :options="__('workflows.operators')" placeholder="—" />
                        <x-ui.input name="condition_value" :label="__('workflows.condition_value')" />
                        <p class="text-xs text-ink-subtle sm:col-span-3">{{ __('workflows.condition_help') }}</p>
                    </fieldset>
                    <x-ui.input name="escalate_after_hours" type="number" min="1" max="720" :label="__('workflows.escalate_after')" />
                    <x-ui.select name="escalate_to_role_key" :label="__('workflows.escalate_to')" :options="$roles" :placeholder="__('workflows.admins')" />
                    <div class="sm:col-span-2"><button class="btn-secondary">{{ __('workflows.add_step') }}</button></div>
                </form>
            </section>
        </div>
        <section class="card h-fit p-6">
            <form method="POST" action="{{ route('tenant.workflows.update', $workflow->id) }}" class="space-y-3" novalidate>@csrf @method('PUT')
                <x-ui.input name="name" :label="__('workflows.name')" :value="$workflow->name" required />
                <x-ui.textarea name="description" :label="__('workflows.description')" :value="$workflow->description" rows="3" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($workflow->is_active) class="accent-[var(--brand-primary)]"> {{ __('workflows.active') }}</label>
                <button class="btn-primary w-full">{{ __('common.save') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
