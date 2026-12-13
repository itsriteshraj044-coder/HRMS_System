@php
    $editing = $form->exists;
    $locked = $editing && $form->submissions()->exists();
    $initial = old('fields') ? array_values(old('fields')) : collect($form->fields ?: [['label' => '', 'type' => 'text', 'options' => null, 'required' => false]])
        ->map(fn ($f) => ['label' => $f['label'], 'type' => $f['type'], 'options' => implode("\n", $f['options'] ?? []), 'required' => (bool) ($f['required'] ?? false)])->all();
@endphp
<x-layouts.tenant :title="$editing ? __('forms.edit') : __('forms.new')">
    <x-ui.page-header :title="$editing ? __('forms.edit') : __('forms.new')">
        <x-slot:actions><a href="{{ route('tenant.forms.index') }}" class="btn-secondary">{{ __('forms.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    <form method="POST" action="{{ $editing ? route('tenant.forms.update', $form) : route('tenant.forms.store') }}" class="grid gap-6 lg:grid-cols-3" novalidate
          x-data="{ fields: @js($initial), add() { this.fields.push({ label: '', type: 'text', options: '', required: false }) }, remove(i) { if (this.fields.length > 1) this.fields.splice(i, 1) } }">
        @csrf
        @if ($editing) @method('PUT') @endif
        <section class="card space-y-3 p-6 lg:col-span-2">
            <h2 class="font-semibold">{{ __('forms.questions') }}</h2>
            @if ($locked)
                <p class="text-sm text-ink-muted">{{ __('forms.locked') }}</p>
                @foreach ($form->fields as $i => $f)
                    <input type="hidden" name="fields[{{ $i }}][label]" value="{{ $f['label'] }}"><input type="hidden" name="fields[{{ $i }}][type]" value="{{ $f['type'] }}">
                    <input type="hidden" name="fields[{{ $i }}][options]" value="{{ implode("\n", $f['options'] ?? []) }}">@if ($f['required'] ?? false)<input type="hidden" name="fields[{{ $i }}][required]" value="1">@endif
                    <p class="text-sm">{{ $i + 1 }}. {{ $f['label'] }} <span class="text-xs text-ink-subtle">({{ __('custom_fields.types.'.$f['type']) }})</span></p>
                @endforeach
            @else
                <template x-for="(f, i) in fields" :key="i">
                    <fieldset class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-6">
                        <input :name="`fields[${i}][label]`" x-model="f.label" placeholder="{{ __('forms.field_label') }}" class="field sm:col-span-3" aria-label="{{ __('forms.field_label') }}">
                        <select :name="`fields[${i}][type]`" x-model="f.type" class="field sm:col-span-2" aria-label="{{ __('forms.field_type') }}">
                            @foreach (__('custom_fields.types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                        <button type="button" class="text-sm text-danger" x-on:click="remove(i)">{{ __('forms.remove_field') }}</button>
                        <textarea :name="`fields[${i}][options]`" x-model="f.options" x-show="f.type === 'select'" rows="3" placeholder="{{ __('forms.field_options') }}" class="field sm:col-span-6" aria-label="{{ __('forms.field_options') }}"></textarea>
                        <label class="flex items-center gap-2 text-sm sm:col-span-6"><input type="checkbox" :name="`fields[${i}][required]`" value="1" x-model="f.required" class="accent-[var(--brand-primary)]"> {{ __('forms.required') }}</label>
                    </fieldset>
                </template>
                <button type="button" class="btn-secondary" x-on:click="add()"><i data-lucide="plus" class="size-4"></i>{{ __('forms.add_field') }}</button>
            @endif
            @foreach ($errors->getMessages() as $key => $messages)@if (str_starts_with($key, 'fields'))<p class="text-sm text-danger">{{ $messages[0] }}</p>@endif @endforeach
        </section>
        <section class="card h-fit space-y-3 p-6">
            <x-ui.input name="title" :label="__('forms.fields.title')" :value="old('title', $form->title)" required />
            <x-ui.textarea name="description" :label="__('forms.fields.description')" :value="old('description', $form->description)" rows="3" />
            <x-ui.select name="status" :label="__('forms.fields.status')" :options="collect(__('forms.statuses'))->only(['draft', 'published', 'closed'])->all()" :value="old('status', $form->status ?? 'draft')" />
            <x-ui.select name="workflow_id" :label="__('forms.fields.workflow')" :options="$workflows" :value="old('workflow_id', $form->workflow_id)" :placeholder="__('forms.no_workflow')" />
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_multiple" value="1" @checked(old('allow_multiple', $form->allow_multiple ?? true)) class="accent-[var(--brand-primary)]"> {{ __('forms.fields.allow_multiple') }}</label>
            <button class="btn-primary w-full">{{ __('common.save') }}</button>
        </section>
    </form>
</x-layouts.tenant>
