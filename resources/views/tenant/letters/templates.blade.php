<x-layouts.tenant :title="__('letters.templates')">
    <x-ui.page-header :title="__('letters.templates')">
        <x-slot:actions><a href="{{ route('tenant.letters.index') }}" class="btn-secondary">{{ __('letters.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($templates as $t)
                <article class="card p-4" x-data="{ edit: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span><span class="font-medium {{ $t->is_active ? '' : 'text-ink-subtle line-through' }}">{{ $t->name }}</span>
                            <span class="block text-xs text-ink-subtle">{{ __('letters.categories.'.$t->category) }} · {{ __('letters.used', ['count' => $t->letters_count]) }}{{ $t->is_requestable ? ' · '.__('letters.fields.is_requestable') : '' }}{{ $t->workflow ? ' · '.$t->workflow->name : '' }}</span></span>
                        <button type="button" class="btn-secondary px-3 py-1 text-xs" x-on:click="edit = !edit">{{ __('common.edit') }}</button>
                    </div>
                    <form method="POST" action="{{ route('tenant.letters.templates.update', $t->id) }}" class="mt-3 space-y-3 border-t border-line pt-3" x-show="edit" x-cloak novalidate>@csrf @method('PUT')
                        @include('tenant.letters.partials.template-fields', ['t' => $t])
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($t->is_active) class="accent-[var(--brand-primary)]"> {{ __('letters.fields.is_active') }}</label>
                        <button class="btn-primary">{{ __('common.save') }}</button>
                    </form>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('letters.none') }}</p>
            @endforelse
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('letters.new_template') }}</h2>
                <form method="POST" action="{{ route('tenant.letters.templates.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.letters.partials.template-fields', ['t' => null])
                    <button class="btn-primary">{{ __('letters.new_template') }}</button>
                </form>
            </section>
        </div>
        <aside class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('letters.placeholders_title') }}</h2>
            <dl class="mt-3 space-y-2 text-sm">
                @foreach ($placeholders as $code => $desc)
                    <div><dt><code class="text-xs">{{ $code }}</code></dt><dd class="text-xs text-ink-subtle">{{ $desc }}</dd></div>
                @endforeach
            </dl>
        </aside>
    </div>
</x-layouts.tenant>
