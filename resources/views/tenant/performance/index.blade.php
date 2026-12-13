<x-layouts.tenant :title="__('performance.title')">
    <x-ui.page-header :title="__('performance.title')">
        <x-slot:actions>
            @can('performance.manage')<a href="{{ route('tenant.performance.cycles') }}" class="btn-secondary">{{ __('performance.cycles') }}</a>@endcan
            <a href="{{ route('tenant.performance.pips') }}" class="btn-secondary">{{ __('performance.pip.title') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($feedbackRequests->isNotEmpty())
        <section class="card p-6" aria-labelledby="fbr-h">
            <h2 id="fbr-h" class="font-semibold">{{ __('performance.feedback.pending_mine') }}</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                @foreach ($feedbackRequests as $f)
                    <li class="flex items-center justify-between py-2"><span>{{ $f->review->employee->display_name }} <span class="text-xs text-ink-subtle">· {{ $f->review->cycle->name }}</span></span>
                        <a href="{{ route('tenant.performance.feedback.show', $f->id) }}" class="btn-secondary px-3 py-1.5 text-xs">{{ __('performance.feedback.give') }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6" aria-labelledby="mine-h">
            <h2 id="mine-h" class="font-semibold">{{ __('performance.my_reviews') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @forelse ($mine as $r)
                    <li class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <a href="{{ route('tenant.performance.reviews.show', $r->id) }}" class="font-medium text-brand hover:underline">{{ $r->cycle->name }}</a>
                            <p class="text-xs text-ink-subtle">{{ __('performance.period', ['from' => $r->cycle->period_start->toFormattedDateString(), 'to' => $r->cycle->period_end->toFormattedDateString()]) }}</p>
                        </div>
                        @include('partials.claim-status', ['status' => $r->status === 'completed' ? 'approved' : 'pending', 'label' => __('performance.statuses.'.$r->status)])
                    </li>
                @empty
                    <li class="py-3 text-sm text-ink-subtle">{{ __('performance.none') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="card p-6" aria-labelledby="todo-h">
            <h2 id="todo-h" class="font-semibold">{{ __('performance.to_review') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @forelse ($toReview as $r)
                    <li class="flex items-center justify-between gap-3 py-3">
                        <div class="flex items-center gap-3">
                            @include('partials.employee-avatar', ['employee' => $r->employee])
                            <div>
                                <a href="{{ route('tenant.performance.reviews.show', $r->id) }}" class="font-medium text-brand hover:underline">{{ $r->employee->display_name }}</a>
                                <p class="text-xs text-ink-subtle">{{ $r->cycle->name }}@if ($r->cycle->due_on) · {{ __('performance.due', ['date' => $r->cycle->due_on->toFormattedDateString()]) }}@endif</p>
                            </div>
                        </div>
                        <a href="{{ route('tenant.performance.reviews.show', $r->id) }}" class="btn-secondary px-3 py-1.5 text-xs">{{ __('performance.view') }}</a>
                    </li>
                @empty
                    <li class="py-3 text-sm text-ink-subtle">{{ __('performance.nothing_to_review') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.tenant>
