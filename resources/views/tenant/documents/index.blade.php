<x-layouts.tenant :title="__('documents.title')">
    <x-ui.page-header :title="__('documents.title')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6" aria-labelledby="co-h">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="co-h" class="font-semibold">{{ __('documents.company') }}</h2>
                    <nav class="flex flex-wrap gap-1">
                        <a href="?" class="btn-secondary px-2 py-1 text-xs {{ $category === null ? 'border-brand text-brand' : '' }}">{{ __('documents.all') }}</a>
                        @foreach (['policy', 'general', 'other'] as $c)
                            <a href="?category={{ $c }}" class="btn-secondary px-2 py-1 text-xs {{ $category === $c ? 'border-brand text-brand' : '' }}">{{ __('documents.categories.'.$c) }}</a>
                        @endforeach
                    </nav>
                </div>
                <ul class="mt-3 divide-y divide-line">
                    @forelse ($company as $d)
                        @php $needs = $d->requires_acknowledgement && $me && ! in_array($d->id.':'.$d->version, $acked, true); @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div>
                                <a href="{{ route('tenant.documents.show', $d) }}" class="font-medium text-brand hover:underline">{{ $d->title }}</a>
                                <p class="text-xs text-ink-subtle">{{ __('documents.categories.'.$d->category) }} · {{ __('documents.version', ['n' => $d->version]) }} · {{ $d->updated_at->toFormattedDateString() }}</p>
                            </div>
                            @if ($needs)
                                <span class="badge bg-warning/10 text-warning">{{ __('documents.needs_ack') }}</span>
                            @elseif ($d->requires_acknowledgement && $me)
                                <span class="badge bg-success/10 text-success">{{ __('documents.acknowledged_badge') }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="py-3 text-sm text-ink-subtle">{{ __('documents.none') }}</li>
                    @endforelse
                </ul>
            </section>

            @if ($me)
                <section class="card p-6" aria-labelledby="my-h">
                    <h2 id="my-h" class="font-semibold">{{ __('documents.mine') }}</h2>
                    <ul class="mt-3 divide-y divide-line">
                        @forelse ($mine as $d)
                            <li class="flex items-center justify-between gap-3 py-3 text-sm">
                                <a href="{{ route('tenant.documents.show', $d) }}" class="font-medium text-brand hover:underline">{{ $d->title }}</a>
                                <span class="text-xs {{ $d->isExpired() ? 'text-danger' : 'text-ink-subtle' }}">{{ __('documents.categories.'.$d->category) }}@if ($d->expires_on) · {{ $d->isExpired() ? __('documents.expired', ['date' => $d->expires_on->toFormattedDateString()]) : __('documents.expires', ['date' => $d->expires_on->toFormattedDateString()]) }}@endif</span>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-ink-subtle">{{ __('documents.none') }}</li>
                        @endforelse
                    </ul>
                </section>
            @endif

            @if ($expiring->isNotEmpty())
                <section class="card p-6" aria-labelledby="exp-h">
                    <h2 id="exp-h" class="font-semibold">{{ __('documents.expiring') }}</h2>
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @foreach ($expiring as $d)
                            <li class="flex justify-between gap-3 py-2">
                                <a href="{{ route('tenant.documents.employee', $d->employee) }}" class="text-brand hover:underline">{{ $d->employee->display_name }} — {{ $d->title }}</a>
                                <span class="{{ $d->isExpired() ? 'text-danger' : 'text-warning' }}">{{ $d->expires_on->toFormattedDateString() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @if ($canManageCompany)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('documents.upload') }}</h2>
                <form method="POST" action="{{ route('tenant.documents.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.documents.partials.upload-fields', ['forEmployee' => false])
                    <button class="btn-primary w-full">{{ __('documents.upload') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
