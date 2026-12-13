@php
    $active = $review->cycle->status === 'active';
    $ratingOptions = $review->cycle->scale();
@endphp
<x-layouts.tenant :title="$review->employee->display_name.' — '.$review->cycle->name">
    <x-ui.page-header :title="$review->employee->display_name.' — '.$review->cycle->name"
        :subtitle="__('performance.period', ['from' => $review->cycle->period_start->toFormattedDateString(), 'to' => $review->cycle->period_end->toFormattedDateString()]).' · '.__('performance.reviewer').': '.($review->reviewer?->display_name ?? '—')">
        <x-slot:actions>
            @include('partials.claim-status', ['status' => $review->status === 'completed' ? 'approved' : 'pending', 'label' => __('performance.statuses.'.$review->status)])
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Self-review --}}
            @if ($review->cycle->self_review)
                <section class="card p-6" aria-labelledby="self-h">
                    <h2 id="self-h" class="font-semibold">{{ __('performance.self_review') }}</h2>
                    @if ($review->self_submitted_at)
                        <p class="mt-2 text-sm"><span class="text-ink-muted">{{ __('performance.self_rating') }}:</span> <span class="font-medium">{{ $ratingOptions[$review->self_rating] ?? $review->self_rating }}</span></p>
                        <p class="mt-2 whitespace-pre-line text-sm">{{ $review->self_comments }}</p>
                        <p class="mt-2 text-xs text-ink-subtle">{{ $review->self_submitted_at->toDayDateTimeString() }}</p>
                    @elseif ($isSubject && $active)
                        <form method="POST" action="{{ route('tenant.performance.reviews.self', $review->id) }}" class="mt-4 space-y-3" novalidate>@csrf
                            <x-ui.select name="self_rating" :label="__('performance.self_rating')" :options="$ratingOptions" value="3" required />
                            <x-ui.textarea name="self_comments" :label="__('performance.self_comments')" rows="8" required />
                            <button class="btn-primary">{{ __('performance.submit_self') }}</button>
                        </form>
                    @else
                        <p class="mt-2 text-sm text-ink-subtle">{{ __('performance.statuses.self_pending') }}</p>
                    @endif
                </section>
            @endif

            {{-- Manager review --}}
            <section class="card p-6" aria-labelledby="mgr-h">
                <h2 id="mgr-h" class="font-semibold">{{ __('performance.manager_review') }}</h2>
                @if ($review->status === 'completed' && $showManager)
                    <p class="mt-2 text-sm"><span class="text-ink-muted">{{ __('performance.manager_rating') }}:</span> <span class="font-semibold">{{ $ratingOptions[$review->manager_rating] ?? $review->manager_rating }}</span></p>
                    <p class="mt-2 whitespace-pre-line text-sm">{{ $review->manager_comments }}</p>
                    @if ($review->strengths)<h3 class="mt-4 text-sm font-medium">{{ __('performance.strengths') }}</h3><p class="whitespace-pre-line text-sm text-ink-muted">{{ $review->strengths }}</p>@endif
                    @if ($review->improvements)<h3 class="mt-4 text-sm font-medium">{{ __('performance.improvements') }}</h3><p class="whitespace-pre-line text-sm text-ink-muted">{{ $review->improvements }}</p>@endif
                    <p class="mt-3 text-xs text-ink-subtle">{{ $review->reviewedBy?->name }} · {{ $review->manager_submitted_at?->toDayDateTimeString() }}</p>
                    @if ($isSubject)
                        @if ($review->acknowledged)
                            <p class="mt-4 text-sm text-success">{{ __('performance.acknowledged_on', ['date' => $review->acknowledged_at->toFormattedDateString()]) }}</p>
                        @else
                            <form method="POST" action="{{ route('tenant.performance.reviews.acknowledge', $review->id) }}" class="mt-4">@csrf<button class="btn-primary">{{ __('performance.acknowledge') }}</button></form>
                        @endif
                    @elseif ($review->acknowledged)
                        <p class="mt-3 text-xs text-success">{{ __('performance.acknowledged_on', ['date' => $review->acknowledged_at->toFormattedDateString()]) }}</p>
                    @endif
                @elseif ($canManagerReview && $active && $review->status === 'manager_pending')
                    @unless ($review->reviewer_employee_id)<p class="mt-1 text-xs text-ink-subtle">{{ __('performance.no_reviewer') }}</p>@endunless
                    <form method="POST" action="{{ route('tenant.performance.reviews.manager', $review->id) }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.select name="manager_rating" :label="__('performance.manager_rating')" :options="$ratingOptions" value="3" required />
                        <x-ui.textarea name="manager_comments" :label="__('performance.manager_comments')" rows="6" required />
                        <x-ui.textarea name="strengths" :label="__('performance.strengths')" rows="3" />
                        <x-ui.textarea name="improvements" :label="__('performance.improvements')" rows="3" />
                        <button class="btn-primary">{{ __('performance.submit_manager') }}</button>
                    </form>
                @else
                    <p class="mt-2 text-sm text-ink-subtle">{{ $isSubject ? __('performance.awaiting_manager') : __('performance.statuses.'.$review->status) }}</p>
                @endif
            </section>
        </div>

        {{-- 360° feedback --}}
        @if ($review->cycle->feedback_enabled && ($feedback || $canRequestFeedback))
            <section class="card p-6 lg:col-span-2 lg:order-last" aria-labelledby="fb-h">
                <h2 id="fb-h" class="font-semibold">{{ __('performance.feedback.title') }}</h2>
                @if ($feedback)
                    <ul class="mt-3 space-y-3 text-sm">
                        @forelse ($feedback['items'] as $f)
                            <li class="rounded-lg border border-line p-4">
                                <div class="flex flex-wrap justify-between gap-2">
                                    <span class="font-medium">{{ $feedback['anonymous'] ? __('performance.feedback.anonymous_giver') : $f->reviewer?->display_name }}
                                        <span class="text-xs font-normal text-ink-subtle">· {{ __('performance.feedback.relationships.'.$f->relationship) }}</span></span>
                                    <span class="text-xs text-ink-muted">{{ $f->status === 'submitted' ? ($ratingOptions[$f->rating] ?? $f->rating) : __('performance.feedback.statuses.'.$f->status) }}</span>
                                </div>
                                @if ($f->status === 'submitted')
                                    <p class="mt-2 text-xs font-medium text-ink-muted">{{ __('performance.feedback.strengths') }}</p><p class="whitespace-pre-line">{{ $f->strengths }}</p>
                                    @if ($f->improvements)<p class="mt-2 text-xs font-medium text-ink-muted">{{ __('performance.feedback.improvements') }}</p><p class="whitespace-pre-line">{{ $f->improvements }}</p>@endif
                                @endif
                            </li>
                        @empty
                            <li class="text-ink-subtle">{{ __('performance.feedback.none') }}</li>
                        @endforelse
                    </ul>
                @endif
                @if ($canRequestFeedback)
                    <form method="POST" action="{{ route('tenant.performance.feedback.request', $review->id) }}" class="mt-4 grid gap-3 sm:grid-cols-3 sm:items-end" novalidate>@csrf
                        <div class="sm:col-span-2">
                            <label for="fb-emp" class="label">{{ __('performance.feedback.colleagues') }}</label>
                            <select id="fb-emp" name="employee_ids[]" multiple size="5" class="field" required>@foreach ($colleagues as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                            @error('employee_ids')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <div class="space-y-3">
                            <x-ui.select name="relationship" :label="__('performance.feedback.relationship')" :options="__('performance.feedback.relationships')" value="peer" />
                            <button class="btn-secondary w-full">{{ __('performance.feedback.request') }}</button>
                        </div>
                        <p class="text-xs text-ink-subtle sm:col-span-3">{{ __('performance.feedback.request_help') }}</p>
                    </form>
                @endif
            </section>
        @endif

        <section class="card h-fit p-6" aria-labelledby="goals-h">
            <h2 id="goals-h" class="font-semibold">{{ __('performance.goals') }}</h2>
            <ul class="mt-3 space-y-3 text-sm">
                @forelse ($goals as $g)
                    <li>
                        <div class="flex justify-between gap-2"><span class="font-medium">{{ $g->title }}</span><span class="tabular-nums text-ink-muted">{{ $g->progress() }}%</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ $g->progress() }}%"></div></div>
                        <p class="mt-1 text-xs text-ink-subtle">{{ __('goals.statuses.'.$g->status) }}@if ($g->weight) · {{ $g->weight }}%@endif</p>
                    </li>
                @empty
                    <li class="text-ink-subtle">{{ __('goals.none') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.tenant>
