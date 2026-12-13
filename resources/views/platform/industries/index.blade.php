<x-layouts.platform :title="__('industries.title')">
    <x-ui.page-header :title="__('industries.title')" :subtitle="__('industries.subtitle')">
        @can('industries.manage')
            <x-slot:actions>
                <a href="{{ route('platform.industries.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('industries.create') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($industries as $i)
            <a href="{{ route('platform.industries.edit', $i) }}" class="card flex flex-col p-5 transition hover:border-brand/40 {{ $i->is_active ? '' : 'opacity-60' }}">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="font-semibold">{{ $i->name }}</h2>
                    <div class="flex shrink-0 gap-1">
                        <span class="badge {{ $i->is_system ? 'bg-surface-sunken text-ink-muted' : 'bg-brand/10 text-brand' }}">{{ $i->is_system ? __('industries.system') : __('industries.custom') }}</span>
                        @unless ($i->is_active)<span class="badge bg-warning/10 text-warning">{{ __('industries.inactive') }}</span>@endunless
                    </div>
                </div>
                <p class="mt-1 line-clamp-2 text-sm text-ink-muted">{{ $i->description }}</p>
                <p class="mt-auto pt-3 text-xs text-ink-subtle">
                    {{ count($i->recommendedModules()) }} {{ __('industries.modules') }} · {{ count($i->configValue('departments')) }} {{ __('industries.parts.departments') }} · {{ __('industries.in_use', ['count' => $i->tenants_count]) }}
                </p>
            </a>
        @endforeach
    </div>
</x-layouts.platform>
