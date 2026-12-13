<x-layouts.tenant :title="$letter->title">
    <x-ui.page-header :title="$letter->title" :subtitle="collect([$letter->number, $letter->employee->display_name, $letter->issued_at ? __('letters.issued_on', ['date' => $letter->issued_at->toFormattedDateString(), 'name' => $letter->issuedBy?->name ?? '—']) : null])->filter()->implode(' · ')">
        <x-slot:actions>
            <a href="{{ route('tenant.letters.index') }}" class="btn-secondary">{{ __('letters.title') }}</a>
            @if ($letter->status === 'issued')<a href="{{ route('tenant.letters.pdf', $letter) }}" class="btn-primary"><i data-lucide="download" class="size-4"></i>{{ __('letters.download') }}</a>@endif
            @include('partials.claim-status', ['status' => $letter->status === 'issued' ? 'approved' : ($letter->status === 'rejected' ? 'rejected' : 'pending'), 'label' => __('letters.statuses.'.$letter->status)])
        </x-slot:actions>
    </x-ui.page-header>
    @if ($letter->status === 'issued')
        <article class="card mx-auto max-w-3xl whitespace-pre-line p-8 font-serif leading-relaxed">{{ $letter->body }}</article>
    @else
        <section class="card p-6 text-sm">
            @if ($letter->purpose)<p><span class="text-ink-muted">{{ __('letters.purpose') }}:</span> {{ $letter->purpose }}</p>@endif
            @if ($letter->decision_note)<p class="mt-2"><span class="text-ink-muted">{{ __('letters.reject_note') }}:</span> {{ $letter->decision_note }}</p>@endif
            @if ($manage && $letter->status === 'requested')<a href="{{ route('tenant.letters.compose', ['letter' => $letter->public_id]) }}" class="btn-primary mt-4">{{ __('letters.compose') }}</a>@endif
        </section>
    @endif
</x-layouts.tenant>
