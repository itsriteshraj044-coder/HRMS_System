<x-layouts.tenant :title="__('workflows.title')">
    <x-ui.page-header :title="__('workflows.title')" :subtitle="__('workflows.help')" />
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($workflows as $w)
                <a href="{{ route('tenant.workflows.edit', $w->id) }}" class="card flex items-center justify-between gap-3 p-4 transition hover:border-brand">
                    <span><span class="font-medium {{ $w->is_active ? '' : 'text-ink-subtle line-through' }}">{{ $w->name }}</span>
                        <span class="block text-xs text-ink-subtle">{{ __('workflows.steps_count', ['count' => $w->steps_count]) }}</span></span>
                    @if ($w->pending_count)<span class="badge bg-warning/10 text-warning">{{ __('workflows.pending_count', ['count' => $w->pending_count]) }}</span>@endif
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('workflows.none') }}</p>
            @endforelse
        </div>
        <div class="space-y-6">
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('workflows.new') }}</h2>
            <form method="POST" action="{{ route('tenant.workflows.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('workflows.name')" required />
                <x-ui.textarea name="description" :label="__('workflows.description')" rows="2" />
                <button class="btn-primary w-full">{{ __('workflows.new') }}</button>
            </form>
        </section>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('workflows.bindings') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('workflows.bindings_help') }}</p>
            <form method="POST" action="{{ route('tenant.workflows.bindings') }}" class="mt-4 space-y-3" novalidate>@csrf @method('PUT')
                @foreach (\App\Services\Workflow\WorkflowBindings::KEYS as $k)
                    <x-ui.select :name="$k" :label="__('workflows.binding_keys.'.$k)" :options="$options" :value="$bindings[$k]" :placeholder="__('workflows.binding_none')" />
                @endforeach
                <button class="btn-secondary w-full">{{ __('common.save') }}</button>
            </form>
        </section>
        </div>
    </div>
</x-layouts.tenant>
