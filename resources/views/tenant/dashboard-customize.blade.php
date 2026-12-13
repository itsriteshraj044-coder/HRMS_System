@php $label = fn ($key) => __('dashboard.widget_names.'.$key) !== 'dashboard.widget_names.'.$key ? __('dashboard.widget_names.'.$key) : \Illuminate\Support\Str::headline($key); @endphp
<x-layouts.tenant :title="__('nav.customize_dashboard')">
    <x-ui.page-header :title="__('nav.customize_dashboard')" :subtitle="__('dashboard.customize_help')">
        <x-slot:actions><a href="{{ route('tenant.dashboard') }}" class="btn-secondary">{{ __('nav.dashboard') }}</a></x-slot:actions>
    </x-ui.page-header>
    @if ($order === [])
        <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('dashboard.no_widgets') }}</p>
    @else
        <p class="text-xs text-ink-subtle">{{ __('dashboard.layout_source.'.$source) }} · {{ __('dashboard.drag_help') }}</p>
        <form method="POST" action="{{ route('tenant.dashboard.customize.update') }}" class="card max-w-2xl" novalidate
              x-data="{ dragging: null,
                        drop(target) { if (this.dragging === null || this.dragging === target) return;
                            const list = this.$refs.list, items = [...list.children], from = items[this.dragging], to = items[target];
                            target > this.dragging ? to.after(from) : to.before(from); this.dragging = null; } }">@csrf
            <ul x-ref="list" class="divide-y divide-line">
                @foreach ($order as $i => $key)
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4" draggable="true"
                        x-on:dragstart="dragging = [...$el.parentNode.children].indexOf($el); $event.dataTransfer.effectAllowed = 'move'"
                        x-on:dragover.prevent x-on:drop.prevent="drop([...$el.parentNode.children].indexOf($el))">
                        <input type="hidden" name="order[]" value="{{ $key }}">
                        <label class="flex items-center gap-3 text-sm">
                            <i data-lucide="grip-vertical" class="size-4 cursor-grab text-ink-subtle" aria-hidden="true"></i>
                            <input type="checkbox" name="visible[]" value="{{ $key }}" @checked(! in_array($key, $hidden, true)) class="accent-[var(--brand-primary)]">
                            <span class="font-medium">{{ $label($key) }}</span></label>
                        <span class="flex items-center gap-2">
                            <select name="sizes[{{ $key }}]" class="field py-1 text-xs" aria-label="{{ __('dashboard.size') }}">
                                @foreach (\App\Support\Dashboard\Widgets::SIZES as $s)<option value="{{ $s }}" @selected(($sizes[$key] ?? 'normal') === $s)>{{ __('dashboard.sizes.'.$s) }}</option>@endforeach
                            </select>
                            <button name="move" value="{{ $key }}:up" class="btn-secondary px-2 py-1" @disabled($i === 0) aria-label="{{ __('dashboard.move_up') }}"><i data-lucide="arrow-up" class="size-4"></i></button>
                            <button name="move" value="{{ $key }}:down" class="btn-secondary px-2 py-1" @disabled($i === count($order) - 1) aria-label="{{ __('dashboard.move_down') }}"><i data-lucide="arrow-down" class="size-4"></i></button>
                        </span>
                    </li>
                @endforeach
            </ul>
            <div class="flex flex-wrap gap-2 border-t border-line p-4">
                <button name="scope" value="me" class="btn-primary">{{ __('dashboard.save_layout') }}</button>
                @if ($source === 'user')<button name="scope" value="reset" class="btn-secondary">{{ __('dashboard.reset_layout') }}</button>@endif
                @if ($canPublish)<button name="scope" value="workspace" class="btn-secondary">{{ __('dashboard.publish_layout') }}</button>@endif
            </div>
        </form>
    @endif
</x-layouts.tenant>
