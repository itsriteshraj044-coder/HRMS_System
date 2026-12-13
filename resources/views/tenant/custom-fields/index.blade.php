<x-layouts.tenant :title="__('custom_fields.title')">
    <x-ui.page-header :title="__('custom_fields.title')" :subtitle="__('custom_fields.help')" />
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($fields as $i => $f)
                <article class="card p-4" x-data="{ edit: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="font-medium {{ $f->is_active ? '' : 'text-ink-subtle line-through' }}">{{ $f->label }}</p>
                            <p class="text-xs text-ink-subtle"><code>{{ "\u{7B}\u{7B}custom.".$f->key."\u{7D}\u{7D}" }}</code> · {{ __('custom_fields.types.'.$f->type) }}{{ $f->is_required ? ' · '.__('custom_fields.fields.is_required') : '' }} · {{ __('custom_fields.values', ['count' => $f->values_count]) }}</p>
                        </div>
                        <span class="flex items-center gap-1">
                            <form method="POST" action="{{ route('tenant.custom-fields.move', $f->id) }}">@csrf<button name="direction" value="up" class="btn-secondary px-2 py-1" @disabled($i === 0) aria-label="{{ __('custom_fields.up') }}"><i data-lucide="arrow-up" class="size-4"></i></button></form>
                            <form method="POST" action="{{ route('tenant.custom-fields.move', $f->id) }}">@csrf<button name="direction" value="down" class="btn-secondary px-2 py-1" @disabled($loop->last) aria-label="{{ __('custom_fields.down') }}"><i data-lucide="arrow-down" class="size-4"></i></button></form>
                            <button type="button" class="btn-secondary px-3 py-1 text-xs" x-on:click="edit = !edit">{{ __('common.edit') }}</button>
                        </span>
                    </div>
                    <form method="POST" action="{{ route('tenant.custom-fields.update', $f->id) }}" class="mt-3 space-y-3 border-t border-line pt-3" x-show="edit" x-cloak novalidate>@csrf @method('PUT')
                        <x-ui.input name="label" :id="'l-'.$f->id" :label="__('custom_fields.fields.label')" :value="$f->label" required />
                        <p class="text-xs text-ink-subtle">{{ __('custom_fields.type_fixed') }}</p>
                        @if ($f->type === 'select')<x-ui.textarea name="options" :id="'o-'.$f->id" :label="__('custom_fields.fields.options')" :value="implode(\"\n\", $f->options ?? [])" rows="3" />@endif
                        <x-ui.input name="help" :id="'h-'.$f->id" :label="__('custom_fields.fields.help')" :value="$f->help" />
                        @foreach (['is_required', 'visible_to_employee', 'is_active'] as $flag)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $flag }}" value="1" @checked($f->{$flag}) class="accent-[var(--brand-primary)]"> {{ __('custom_fields.fields.'.$flag) }}</label>
                        @endforeach
                        <button class="btn-primary">{{ __('common.save') }}</button>
                    </form>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('custom_fields.none') }}</p>
            @endforelse
        </div>
        <section class="card h-fit p-6" x-data="{ type: 'text' }">
            <h2 class="font-semibold">{{ __('custom_fields.new') }}</h2>
            <form method="POST" action="{{ route('tenant.custom-fields.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="label" :label="__('custom_fields.fields.label')" required />
                <x-ui.input name="key" :label="__('custom_fields.fields.key')" />
                <div>
                    <label for="cf-type" class="label">{{ __('custom_fields.fields.type') }}</label>
                    <select id="cf-type" name="type" x-model="type" class="field">@foreach (__('custom_fields.types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                </div>
                <div x-show="type === 'select'" x-cloak><x-ui.textarea name="options" :label="__('custom_fields.fields.options')" rows="4" /></div>
                <x-ui.input name="help" :label="__('custom_fields.fields.help')" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_required" value="1" class="accent-[var(--brand-primary)]"> {{ __('custom_fields.fields.is_required') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="visible_to_employee" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('custom_fields.fields.visible_to_employee') }}</label>
                <button class="btn-primary w-full">{{ __('custom_fields.new') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
