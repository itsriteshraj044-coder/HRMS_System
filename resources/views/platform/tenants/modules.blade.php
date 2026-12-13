<x-layouts.platform :title="__('modules_ui.title')">
    @include('platform.tenants._tabs')
    @error('modules') <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div> @enderror

    @php $canEdit = auth('platform')->user()->can('tenants.modules'); @endphp
    <form method="POST" action="{{ route('platform.tenants.modules.update', $tenant) }}" class="space-y-6">
        @csrf @method('PUT')
        <p class="text-sm text-ink-muted">{{ __('modules_ui.subtitle') }}</p>
        @foreach ($catalogue as $category => $items)
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('modules_ui.categories.'.$category) }}</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($items as $m)
                        <label class="flex items-start gap-3 rounded-lg border border-line p-3 {{ $m->is_core ? 'opacity-80' : 'cursor-pointer hover:bg-surface-sunken' }}">
                            <input type="checkbox" name="modules[]" value="{{ $m->key }}" class="mt-0.5 size-4 accent-[var(--brand-primary)]"
                                   @checked(in_array($m->key, $enabled, true)) @disabled($m->is_core || ! $canEdit)>
                            <span class="min-w-0">
                                <span class="block text-sm font-medium">{{ $m->name }}</span>
                                <span class="block text-xs text-ink-subtle">{{ $m->description }}</span>
                                @if ($m->dependencyKeys())
                                    <span class="mt-1 block text-xs text-ink-subtle">{{ __('modules_ui.requires', ['modules' => collect($m->dependencyKeys())->implode(', ')]) }}</span>
                                @endif
                                @if ($m->is_core)<span class="badge mt-1 bg-brand/10 text-brand">{{ __('modules_ui.core') }}</span>@elseif (! $m->is_available)<span class="badge mt-1 bg-surface-sunken text-ink-subtle">{{ __('modules_ui.coming_soon') }}</span>@endif
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
        @if ($canEdit)
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cascade" value="1" class="size-4"> {{ __('modules_ui.cascade') }}</label>
            <button type="submit" class="btn-primary">{{ __('modules_ui.save') }}</button>
        @endif
    </form>
</x-layouts.platform>
