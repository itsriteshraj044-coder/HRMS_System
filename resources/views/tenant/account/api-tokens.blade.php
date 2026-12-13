<x-layouts.tenant :title="__('api.title')">
    <x-ui.page-header :title="__('api.title')" :subtitle="__('api.help')" />

    @if ($plain)
        <section class="card border-warning/50 bg-warning/5 p-5" role="alert">
            <p class="text-sm font-medium">{{ __('api.copy_now') }}</p>
            <code class="mt-2 block break-all rounded-lg bg-surface-sunken p-3 text-sm" x-data x-on:click="navigator.clipboard?.writeText($el.textContent.trim())">{{ $plain }}</code>
        </section>
    @endif

    <section class="card p-5 text-sm">
        <p><span class="text-ink-muted">{{ __('api.base_url') }}:</span> <code class="break-all">{{ $base }}</code></p>
        <p class="mt-1 text-xs text-ink-subtle">{{ __('api.docs_hint') }}</p>
    </section>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($tokens as $t)
                    @php $expired = $t->expires_at?->isPast(); @endphp
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                        <div>
                            <p class="font-medium {{ $expired ? 'text-ink-subtle line-through' : '' }}">{{ $t->name }}
                                <span class="badge ms-1 bg-surface-sunken text-ink-muted">{{ in_array('write', $t->abilities ?? [], true) ? __('api.access_options.write') : __('api.access_options.read') }}</span></p>
                            <p class="text-xs text-ink-subtle">{{ __('api.created_at', ['date' => $t->created_at->toFormattedDateString()]) }} ·
                                {{ $t->last_used_at ? __('api.last_used', ['date' => $t->last_used_at->diffForHumans()]) : __('api.never_used') }} ·
                                {{ $expired ? __('api.expired') : __('api.expires', ['date' => $t->expires_at?->toFormattedDateString() ?? '—']) }}</p>
                        </div>
                        <form method="POST" action="{{ route('tenant.account.api-tokens.destroy', $t->id) }}">@csrf @method('DELETE')<button class="text-sm text-danger hover:underline">{{ __('api.revoke') }}</button></form>
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-ink-subtle">{{ __('api.none') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('api.new') }}</h2>
            <form method="POST" action="{{ route('tenant.account.api-tokens.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('api.name')" required />
                <x-ui.select name="access" :label="__('api.access')" :options="__('api.access_options')" value="read" />
                <x-ui.select name="expires_in_days" :label="__('api.expires_in')" :options="collect([7, 30, 90, 365])->mapWithKeys(fn ($d) => [$d => __('api.days', ['count' => $d])])->all()" value="30" />
                <button class="btn-primary w-full">{{ __('api.new') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
