@php
    $title = $industry ? __('industries.edit_title', ['name' => $industry->name]) : __('industries.create_title');
    $canManage = auth('platform')->user()->can('industries.manage');
    $json = fn ($key) => old('json.'.$key, json_encode($config[$key] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $list = fn ($key) => old('lists.'.$key, implode("\n", $config[$key] ?? []));
@endphp
<x-layouts.platform :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$industry?->key">
        <x-slot:actions>
            <a href="{{ route('platform.industries.index') }}" class="btn-secondary">{{ __('industries.back') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">
            <ul class="list-disc ps-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $industry ? route('platform.industries.update', $industry) : route('platform.industries.store') }}" class="space-y-6" novalidate>
        @csrf
        @if ($industry) @method('PUT') @endif
        <fieldset @disabled(! $canManage) class="space-y-6">
            <section class="card grid gap-5 p-6 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('industries.name')" :value="$industry?->name" required />
                <x-ui.input name="icon" :label="__('industries.icon')" :value="$industry?->icon ?? 'building'" />
                <div class="space-y-1.5 sm:col-span-2">
                    <label for="description" class="block text-sm font-medium">{{ __('industries.description') }}</label>
                    <textarea id="description" name="description" rows="2" class="field">{{ old('description', $industry?->description) }}</textarea>
                </div>
                @if ($industry)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-[var(--brand-primary)]" @checked(old('is_active', $industry->is_active))> {{ __('industries.active') }}</label>
                @endif
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('industries.modules') }}</h2>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($catalogue as $m)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="recommended_modules[]" value="{{ $m->key }}" class="size-4 accent-[var(--brand-primary)]" @checked(in_array($m->key, old('recommended_modules', $config['recommended_modules'] ?? []), true))> {{ $m->name }}</label>
                    @endforeach
                </div>
            </section>

            <section class="card p-6">
                <p class="text-xs text-ink-subtle">{{ __('industries.lists_help') }}</p>
                <div class="mt-4 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    @foreach (\App\Services\Catalogue\IndustryTemplateService::LIST_KEYS as $key)
                        <div class="space-y-1.5">
                            <label for="list-{{ $key }}" class="block text-sm font-medium">{{ __('industries.parts.'.$key) }}</label>
                            <textarea id="list-{{ $key }}" name="lists[{{ $key }}]" rows="8" class="field font-mono text-xs">{{ $list($key) }}</textarea>
                            @error('lists.'.$key) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="card p-6">
                <p class="text-xs text-ink-subtle">{{ __('industries.json_help') }}</p>
                <div class="mt-4 grid gap-5 lg:grid-cols-2">
                    @foreach (\App\Http\Controllers\Platform\IndustryController::JSON_KEYS as $key)
                        <div class="space-y-1.5">
                            <label for="json-{{ $key }}" class="block text-sm font-medium">{{ __('industries.parts.'.$key) }}</label>
                            <textarea id="json-{{ $key }}" name="json[{{ $key }}]" rows="10" spellcheck="false" class="field font-mono text-xs @error('json.'.$key) field-error @enderror">{{ $json($key) }}</textarea>
                            @error('json.'.$key) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
            </section>

            @if ($canManage)
                <button type="submit" class="btn-primary">{{ __('industries.save') }}</button>
            @endif
        </fieldset>
    </form>

    @if ($industry && $canManage)
        <div class="grid gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('platform.industries.duplicate', $industry) }}" class="card flex flex-wrap items-end gap-3 p-6">
                @csrf
                <x-ui.input name="name" id="dup-name" :label="__('industries.duplicate_name')" :value="$industry->name.' (copy)'" class="flex-1" />
                <button class="btn-secondary">{{ __('industries.duplicate') }}</button>
            </form>
            @unless ($industry->is_system)
                <form method="POST" action="{{ route('platform.industries.destroy', $industry) }}" class="card flex items-end p-6" x-data x-on:submit="if (! confirm(@js(__('common.confirm_title')))) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button class="btn-secondary text-danger"><i data-lucide="trash-2" class="size-4"></i>{{ __('industries.delete') }}</button>
                </form>
            @endunless
        </div>
    @endif
</x-layouts.platform>
