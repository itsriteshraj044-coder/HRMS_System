<x-layouts.tenant :title="__('surveys.title')">
    <x-ui.page-header :title="__('surveys.title')" />
    <section aria-labelledby="open-h">
        <h2 id="open-h" class="mb-3 font-semibold">{{ __('surveys.open') }}</h2>
        <div class="grid gap-3 md:grid-cols-2">
            @forelse ($open as $s)
                <a href="{{ route('tenant.surveys.show', $s) }}" class="card block p-5 transition hover:border-brand">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="font-medium">{{ $s->title }}</h3>
                        @if (in_array($s->id, $answered, true))<span class="badge bg-success/10 text-success">{{ __('surveys.answered') }}</span>@else<span class="badge bg-brand/10 text-brand">{{ __('surveys.take') }}</span>@endif
                    </div>
                    @if ($s->description)<p class="mt-1 line-clamp-2 text-sm text-ink-muted">{{ $s->description }}</p>@endif
                    @if ($s->closes_on)<p class="mt-2 text-xs text-ink-subtle">{{ __('surveys.closes', ['date' => $s->closes_on->toFormattedDateString()]) }}</p>@endif
                </a>
            @empty
                <p class="card p-6 text-sm text-ink-subtle md:col-span-2">{{ __('surveys.none_open') }}</p>
            @endforelse
        </div>
    </section>

    @if ($manage)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card overflow-x-auto lg:col-span-2" aria-labelledby="all-h">
                <h2 id="all-h" class="p-4 font-semibold">{{ __('surveys.manage') }}</h2>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @foreach ($all as $s)
                            <tr>
                                <td class="px-4 py-3 font-medium">{{ $s->title }}<p class="text-xs text-ink-subtle">{{ __('surveys.responses', ['count' => $s->responses_count]) }}{{ $s->is_anonymous ? ' · '.__('surveys.fields.is_anonymous') : '' }}</p></td>
                                <td class="px-4 py-3"><span class="badge bg-surface-sunken text-ink-muted">{{ __('surveys.statuses.'.$s->status) }}</span></td>
                                <td class="px-4 py-3 text-end">
                                    <a href="{{ route('tenant.surveys.edit', $s) }}" class="text-brand hover:underline">{{ __('surveys.edit') }}</a>
                                    @if ($s->status !== 'draft')· <a href="{{ route('tenant.surveys.results', $s) }}" class="text-brand hover:underline">{{ __('surveys.results') }}</a>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('surveys.new') }}</h2>
                <form method="POST" action="{{ route('tenant.surveys.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="title" :label="__('surveys.fields.title')" required />
                    <x-ui.textarea name="description" :label="__('surveys.fields.description')" rows="3" />
                    <x-ui.input name="closes_on" type="date" :label="__('surveys.fields.closes_on')" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_anonymous" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('surveys.fields.is_anonymous') }}</label>
                    <button class="btn-primary w-full">{{ __('surveys.new') }}</button>
                </form>
            </section>
        </div>
    @endif
</x-layouts.tenant>
