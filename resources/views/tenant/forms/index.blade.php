<x-layouts.tenant :title="__('forms.title')">
    <x-ui.page-header :title="__('forms.title')">
        <x-slot:actions>@if ($manage)<a href="{{ route('tenant.forms.create') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('forms.new') }}</a>@endif</x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-2">
        <section aria-labelledby="av-h">
            <h2 id="av-h" class="mb-3 font-semibold">{{ __('forms.available') }}</h2>
            <div class="space-y-2">
                @forelse ($published as $f)
                    <a href="{{ route('tenant.forms.show', $f) }}" class="card block p-4 transition hover:border-brand">
                        <p class="font-medium">{{ $f->title }}</p>
                        @if ($f->description)<p class="line-clamp-2 text-sm text-ink-muted">{{ $f->description }}</p>@endif
                    </a>
                @empty
                    <p class="card p-6 text-sm text-ink-subtle">{{ __('forms.none') }}</p>
                @endforelse
            </div>
        </section>
        @if ($me)
            <section class="card p-6" aria-labelledby="my-h">
                <h2 id="my-h" class="font-semibold">{{ __('forms.my_submissions') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($mine as $s)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <a href="{{ route('tenant.forms.submission', $s) }}" class="text-brand hover:underline">{{ $s->form->title }} · {{ $s->created_at->toFormattedDateString() }}</a>
                            @include('partials.claim-status', ['status' => $s->status, 'label' => __('forms.statuses.'.$s->status)])
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ __('forms.no_submissions') }}</li>
                    @endforelse
                </ul>
            </section>
        @endif
    </div>
    @if ($manage)
        <section class="card overflow-x-auto" aria-labelledby="all-h">
            <h2 id="all-h" class="p-4 font-semibold">{{ __('forms.manage') }}</h2>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-line">
                    @foreach ($all as $f)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $f->title }}<p class="text-xs text-ink-subtle">{{ $f->workflow?->name ?? __('forms.no_workflow') }}</p></td>
                            <td class="px-4 py-3"><span class="badge bg-surface-sunken text-ink-muted">{{ __('forms.statuses.'.$f->status) }}</span></td>
                            <td class="px-4 py-3 text-end">
                                <a href="{{ route('tenant.forms.submissions', $f) }}" class="text-brand hover:underline">{{ __('forms.submissions_count', ['count' => $f->submissions_count]) }}</a> ·
                                <a href="{{ route('tenant.forms.edit', $f) }}" class="text-brand hover:underline">{{ __('common.edit') }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.tenant>
