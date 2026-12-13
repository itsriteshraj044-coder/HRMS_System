@php $typeLabel = __('lifecycle.types.'.$type); @endphp
<x-layouts.tenant :title="__('lifecycle.templates_title', ['type' => $typeLabel])">
    <x-ui.page-header :title="__('lifecycle.templates_title', ['type' => $typeLabel])">
        <x-slot:actions><a href="{{ route('tenant.lifecycle.'.$type) }}" class="btn-secondary">{{ __('lifecycle.checklists_title', ['type' => $typeLabel]) }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @forelse ($templates as $tpl)
                <section class="card p-6">
                    <h2 class="font-semibold">{{ $tpl->name }} @if ($tpl->is_default)<span class="badge bg-brand/10 text-brand">{{ __('lifecycle.default') }}</span>@endif</h2>
                    <ol class="mt-3 divide-y divide-line text-sm">
                        @forelse ($tpl->items as $item)
                            <li class="flex items-start justify-between gap-3 py-2">
                                <div>
                                    <p class="font-medium">{{ $item->title }}</p>
                                    <p class="text-xs text-ink-subtle">{{ __('lifecycle.assignees.'.$item->assignee) }} · {{ $item->due_offset_days >= 0 ? '+' : '' }}{{ $item->due_offset_days }}d</p>
                                    @if ($item->description)<p class="text-xs text-ink-muted">{{ $item->description }}</p>@endif
                                </div>
                                <form method="POST" action="{{ route('tenant.lifecycle.templates.items.destroy', [$tpl->id, $item->id]) }}">@csrf @method('DELETE')
                                    <button class="text-xs text-danger hover:underline">{{ __('common.delete') }}</button>
                                </form>
                            </li>
                        @empty
                            <li class="py-2 text-ink-subtle">{{ __('lifecycle.no_tasks') }}</li>
                        @endforelse
                    </ol>
                    <form method="POST" action="{{ route('tenant.lifecycle.templates.items.store', $tpl->id) }}" class="mt-4 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                        <input name="title" placeholder="{{ __('lifecycle.item_title') }}" class="field sm:col-span-2" aria-label="{{ __('lifecycle.item_title') }}" required>
                        <select name="assignee" class="field" aria-label="{{ __('lifecycle.assignee') }}">@foreach (__('lifecycle.assignees') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <input name="due_offset_days" type="number" value="0" min="-365" max="365" class="field" aria-label="{{ __('lifecycle.offset') }}" title="{{ __('lifecycle.offset') }}">
                        <input name="description" placeholder="{{ __('lifecycle.item_description') }}" class="field sm:col-span-3" aria-label="{{ __('lifecycle.item_description') }}">
                        <button class="btn-secondary">{{ __('lifecycle.add_item') }}</button>
                    </form>
                </section>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('lifecycle.empty') }}</p>
            @endforelse
            @if ($errors->any())<p class="text-sm text-danger">{{ $errors->first() }}</p>@endif
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('lifecycle.new_template') }}</h2>
            <form method="POST" action="{{ route('tenant.lifecycle.'.$type.'.templates.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('lifecycle.template_name')" required />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default" value="1" class="accent-[var(--brand-primary)]"> {{ __('lifecycle.make_default') }}</label>
                <button class="btn-primary w-full">{{ __('lifecycle.new_template') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
