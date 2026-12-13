<x-layouts.tenant :title="$survey->title">
    <x-ui.page-header :title="$survey->title" :subtitle="__('surveys.statuses.'.$survey->status).($survey->is_anonymous ? ' · '.__('surveys.fields.is_anonymous') : '')">
        <x-slot:actions>
            <a href="{{ route('tenant.surveys.index') }}" class="btn-secondary">{{ __('surveys.title') }}</a>
            @if ($survey->status !== 'draft')<a href="{{ route('tenant.surveys.results', $survey) }}" class="btn-secondary">{{ __('surveys.results') }}</a>@endif
            <form method="POST" action="{{ route('tenant.surveys.status', $survey) }}" class="flex items-center gap-2">@csrf
                @if ($survey->status === 'draft')
                    <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="notify" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('surveys.notify') }}</label>
                    <button name="status" value="open" class="btn-primary">{{ __('surveys.open_survey') }}</button>
                @elseif ($survey->status === 'open')
                    <button name="status" value="closed" class="btn-secondary">{{ __('surveys.close_survey') }}</button>
                @endif
            </form>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2" aria-labelledby="q-h">
            <h2 id="q-h" class="font-semibold">{{ __('surveys.questions') }}</h2>
            <ol class="mt-3 divide-y divide-line">
                @forelse ($survey->questions as $i => $q)
                    <li class="flex items-start justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ $i + 1 }}. {{ $q->label }}</p>
                            <p class="text-xs text-ink-subtle">{{ __('surveys.types.'.$q->type) }} · {{ $q->is_required ? __('surveys.required') : __('surveys.optional') }}@if ($q->options) · {{ implode(' / ', $q->options) }}@endif</p>
                        </div>
                        @if ($survey->status === 'draft')
                            <form method="POST" action="{{ route('tenant.surveys.questions.destroy', [$survey, $q->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('surveys.remove') }}</button></form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-ink-subtle">{{ __('surveys.no_questions') }}</li>
                @endforelse
            </ol>
        </section>
        @if ($survey->status === 'draft')
            <section class="card h-fit p-6" x-data="{ type: 'rating' }">
                <h2 class="font-semibold">{{ __('surveys.add_question') }}</h2>
                <form method="POST" action="{{ route('tenant.surveys.questions.store', $survey) }}" class="mt-4 space-y-3" novalidate>@csrf
                    <div>
                        <label for="qt" class="label">{{ __('surveys.type') }}</label>
                        <select id="qt" name="type" x-model="type" class="field">@foreach (__('surveys.types') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </div>
                    <x-ui.textarea name="label" :label="__('surveys.label')" rows="2" required />
                    <div x-show="type === 'single' || type === 'multiple'" x-cloak><x-ui.textarea name="options" :label="__('surveys.options')" rows="4" /></div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_required" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('surveys.required') }}</label>
                    <button class="btn-primary w-full">{{ __('surveys.add_question') }}</button>
                </form>
            </section>
        @else
            <p class="card h-fit p-6 text-sm text-ink-subtle">{{ __('surveys.locked') }}</p>
        @endif
    </div>
</x-layouts.tenant>
