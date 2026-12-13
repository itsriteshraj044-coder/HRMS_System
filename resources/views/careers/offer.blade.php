<x-layouts.public :tenant="$tenant" :title="__('careers.offer_title').' — '.$tenant->name">
    @if (! $offer)
        <p class="card p-10 text-center text-sm text-ink-muted">{{ __('careers.offer_invalid') }}</p>
    @else
        <article class="card p-6">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('careers.offer_for', ['job' => $offer->application->opening->title]) }}</h1>
            <p class="mt-1 text-sm text-ink-muted">{{ $offer->application->candidate->fullName() }}</p>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                @if ($offer->designation)
                    <div><dt class="text-ink-muted">{{ __('recruitment.fields.designation') }}</dt><dd class="font-medium">{{ $offer->designation->name }}</dd></div>
                @endif
                <div><dt class="text-ink-muted">{{ __('recruitment.annual_salary') }}</dt><dd class="font-medium">{{ money($offer->annual_salary_minor, $offer->currency) }}</dd></div>
                <div><dt class="text-ink-muted">{{ __('recruitment.joining_date') }}</dt><dd class="font-medium">{{ $offer->joining_date->toFormattedDateString() }}</dd></div>
                <div><dt class="text-ink-muted">{{ __('recruitment.expires_on') }}</dt><dd class="font-medium">{{ $offer->expires_on->toFormattedDateString() }}</dd></div>
            </dl>
            @if ($offer->terms)
                <div class="mt-5 whitespace-pre-line border-t border-line pt-5 text-sm leading-relaxed">{{ $offer->terms }}</div>
            @endif
            <form method="POST" action="{{ route('tenant.careers.respond', $token) }}" class="mt-6 flex flex-wrap gap-3">@csrf
                <button name="response" value="accept" class="btn-primary">{{ __('careers.accept') }}</button>
                <button name="response" value="decline" class="btn-secondary">{{ __('careers.decline') }}</button>
            </form>
        </article>
    @endif
</x-layouts.public>
