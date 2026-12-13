<x-layouts.tenant :title="__('letters.title')">
    <x-ui.page-header :title="__('letters.title')">
        <x-slot:actions>@if ($manage)<a href="{{ route('tenant.letters.templates') }}" class="btn-secondary">{{ __('letters.templates') }}</a>@endif</x-slot:actions>
    </x-ui.page-header>

    @if ($manage)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card p-6 lg:col-span-2" aria-labelledby="q-h">
                <h2 id="q-h" class="font-semibold">{{ __('letters.queue') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($queue as $l)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <span><span class="font-medium">{{ $l->employee->display_name }}</span> · {{ $l->template?->name ?? $l->title }}
                                @if ($l->purpose)<span class="block text-xs text-ink-subtle">{{ $l->purpose }}</span>@endif</span>
                            <span class="flex gap-2">
                                <a href="{{ route('tenant.letters.compose', ['letter' => $l->public_id]) }}" class="btn-primary px-3 py-1.5 text-xs">{{ __('letters.compose') }}</a>
                                <form method="POST" action="{{ route('tenant.letters.reject', $l) }}" class="flex gap-1" novalidate>@csrf
                                    <input name="decision_note" placeholder="{{ __('letters.reject_note') }}" class="field w-36 py-1 text-xs" aria-label="{{ __('letters.reject_note') }}">
                                    <button class="btn-secondary px-3 py-1.5 text-xs">{{ __('letters.reject') }}</button>
                                </form>
                            </span>
                        </li>
                    @empty
                        <li class="py-3 text-ink-subtle">{{ __('letters.queue_empty') }}</li>
                    @endforelse
                </ul>
            </section>
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('letters.new') }}</h2>
                @if ($templates)
                    <form method="GET" action="{{ route('tenant.letters.compose') }}" class="mt-4 space-y-3">
                        <x-ui.select name="employee" :label="__('letters.employee')" :options="$employees" required />
                        <x-ui.select name="template" :label="__('letters.template')" :options="$templates" required />
                        <button class="btn-primary w-full">{{ __('letters.compose') }}</button>
                    </form>
                @else
                    <p class="mt-3 text-sm text-ink-subtle"><a href="{{ route('tenant.letters.templates') }}" class="text-brand hover:underline">{{ __('letters.new_template') }}</a></p>
                @endif
            </section>
        </div>
        @if ($issued && $issued->isNotEmpty())
            <section class="card overflow-x-auto" aria-labelledby="is-h">
                <h2 id="is-h" class="p-4 font-semibold">{{ __('letters.issued_list') }}</h2>
                <table class="w-full text-sm"><tbody class="divide-y divide-line">
                    @foreach ($issued as $l)
                        <tr><td class="px-4 py-3"><a href="{{ route('tenant.letters.show', $l) }}" class="text-brand hover:underline">{{ $l->number }} — {{ $l->title }}</a></td>
                            <td class="px-4 py-3">{{ $l->employee->display_name }}</td><td class="px-4 py-3 text-end text-ink-subtle">{{ $l->issued_at?->toFormattedDateString() }}</td></tr>
                    @endforeach
                </tbody></table>
            </section>
            {{ $issued->links() }}
        @endif
    @endif

    @if ($me)
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card p-6 lg:col-span-2" aria-labelledby="m-h">
                <h2 id="m-h" class="font-semibold">{{ __('letters.mine') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($mine as $l)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <a href="{{ route('tenant.letters.show', $l) }}" class="text-brand hover:underline">{{ $l->title }}{{ $l->number ? ' · '.$l->number : '' }}</a>
                            @include('partials.claim-status', ['status' => $l->status === 'issued' ? 'approved' : ($l->status === 'rejected' ? 'rejected' : 'pending'), 'label' => __('letters.statuses.'.$l->status)])
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ __('letters.none') }}</li>
                    @endforelse
                </ul>
            </section>
            @if ($requestable->isNotEmpty())
                @can('hr_letters.request')
                    <section class="card h-fit p-6">
                        <h2 class="font-semibold">{{ __('letters.request') }}</h2>
                        <form method="POST" action="{{ route('tenant.letters.request') }}" class="mt-4 space-y-3" novalidate>@csrf
                            <x-ui.select name="letter_template_id" :label="__('letters.request_type')" :options="$requestable->pluck('name', 'id')->all()" required />
                            <x-ui.textarea name="purpose" :label="__('letters.purpose')" rows="3" required />
                            <button class="btn-primary w-full">{{ __('letters.submit_request') }}</button>
                        </form>
                    </section>
                @endcan
            @endif
        </div>
    @endif
</x-layouts.tenant>
