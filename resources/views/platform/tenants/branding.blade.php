<x-layouts.platform :title="__('branding.title')">
    @include('platform.tenants._tabs')
    @error('branding') <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div> @enderror

    <form method="POST" action="{{ route('platform.tenants.branding.update', $tenant) }}" enctype="multipart/form-data" class="space-y-6" novalidate>
        @csrf @method('PUT')
        @include('partials.branding-fields', ['editable' => null])

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('branding.sections.modules') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('branding.modules_help') }}</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($modules as $m)
                    <x-ui.input :name="'module_labels['.$m->key.']'" :label="$m->name" :value="data_get($branding->module_labels, $m->key)" :placeholder="$m->name" />
                @endforeach
            </div>
            <label class="mt-6 flex items-center gap-3 text-sm">
                <input type="hidden" name="show_powered_by" value="0">
                <input type="checkbox" name="show_powered_by" value="1" class="size-4 accent-[var(--brand-primary)]" @checked(old('show_powered_by', $branding->show_powered_by))>
                {{ __('branding.fields.show_powered_by') }}
            </label>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('branding.sections.delegation') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('branding.delegation_help') }}</p>
            <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($delegable as $f)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="tenant_editable_fields[]" value="{{ $f }}" class="size-4 accent-[var(--brand-primary)]" @checked(in_array($f, $branding->tenant_editable_fields ?? [], true))>
                        {{ __('branding.fields.'.$f) }}
                    </label>
                @endforeach
            </div>
        </section>

        <button type="submit" class="btn-primary">{{ __('branding.save') }}</button>
    </form>
</x-layouts.platform>
