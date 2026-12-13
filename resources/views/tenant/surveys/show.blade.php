<x-layouts.tenant :title="$survey->title">
    <x-ui.page-header :title="$survey->title" :subtitle="$survey->closes_on ? __('surveys.closes', ['date' => $survey->closes_on->toFormattedDateString()]) : null">
        <x-slot:actions><a href="{{ route('tenant.surveys.index') }}" class="btn-secondary">{{ __('surveys.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    @if ($survey->description)<p class="text-ink-muted">{{ $survey->description }}</p>@endif
    <p class="card p-4 text-sm text-ink-muted">{{ $survey->is_anonymous ? __('surveys.anonymous_note') : __('surveys.named_note') }}</p>

    @if ($answered)
        <p class="card p-10 text-center text-sm">{{ __('surveys.already') }}</p>
    @elseif (! $survey->isOpen())
        <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('surveys.errors.closed') }}</p>
    @elseif ($me)
        <form method="POST" action="{{ route('tenant.surveys.respond', $survey) }}" class="space-y-4" novalidate>@csrf
            @foreach ($survey->questions as $i => $q)
                <fieldset class="card p-5">
                    <legend class="sr-only">{{ $q->label }}</legend>
                    <p class="font-medium">{{ $i + 1 }}. {{ $q->label }} @unless ($q->is_required)<span class="text-xs font-normal text-ink-subtle">({{ __('surveys.optional') }})</span>@endunless</p>
                    <div class="mt-3">
                        @switch($q->type)
                            @case('rating')
                                <div class="flex gap-2">@for ($r = 1; $r <= 5; $r++)<label class="flex cursor-pointer flex-col items-center gap-1 text-sm"><input type="radio" name="answers[{{ $q->id }}]" value="{{ $r }}" @checked(old('answers.'.$q->id) == $r) class="accent-[var(--brand-primary)]"> {{ $r }}</label>@endfor</div>
                                @break
                            @case('nps')
                                <div class="flex flex-wrap gap-2">@for ($r = 0; $r <= 10; $r++)<label class="flex cursor-pointer flex-col items-center gap-1 text-sm"><input type="radio" name="answers[{{ $q->id }}]" value="{{ $r }}" @checked(old('answers.'.$q->id) === (string) $r) class="accent-[var(--brand-primary)]"> {{ $r }}</label>@endfor</div>
                                <p class="mt-1 flex justify-between text-xs text-ink-subtle"><span>{{ __('surveys.not_likely') }}</span><span>{{ __('surveys.very_likely') }}</span></p>
                                @break
                            @case('single')
                                @foreach ($q->options ?? [] as $o)<label class="flex items-center gap-2 py-1 text-sm"><input type="radio" name="answers[{{ $q->id }}]" value="{{ $o }}" @checked(old('answers.'.$q->id) === $o) class="accent-[var(--brand-primary)]"> {{ $o }}</label>@endforeach
                                @break
                            @case('multiple')
                                @foreach ($q->options ?? [] as $o)<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="answers[{{ $q->id }}][]" value="{{ $o }}" @checked(in_array($o, (array) old('answers.'.$q->id, []), true)) class="accent-[var(--brand-primary)]"> {{ $o }}</label>@endforeach
                                @break
                            @default
                                <textarea name="answers[{{ $q->id }}]" rows="3" maxlength="3000" class="field" aria-label="{{ $q->label }}">{{ old('answers.'.$q->id) }}</textarea>
                        @endswitch
                    </div>
                    @error('answers.'.$q->id)<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
                </fieldset>
            @endforeach
            @error('answers')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            <button class="btn-primary">{{ __('surveys.submit') }}</button>
        </form>
    @endif
</x-layouts.tenant>
