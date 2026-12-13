<a href="{{ route('tenant.learning.show', $a->course) }}" class="card block p-4 transition hover:border-brand">
    <div class="flex items-start justify-between gap-2">
        <p class="font-medium">{{ $a->course->title }}</p>
        @php $st = $a->isOverdue() ? 'overdue' : $a->status; @endphp
        @include('partials.claim-status', ['status' => match ($st) { 'completed' => 'approved', 'overdue' => 'rejected', default => 'pending' }, 'label' => __('learning.statuses.'.$st)])
    </div>
    <div class="mt-2 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ $a->progress }}%"></div></div>
    <p class="mt-1 text-xs text-ink-subtle">
        @if ($a->status === 'completed')
            {{ __('learning.completed_on', ['date' => $a->completed_at->toFormattedDateString()]) }}
            @if ($a->expires_on) · <span class="{{ $a->isExpired() ? 'text-danger' : '' }}">{{ $a->isExpired() ? __('learning.expired', ['date' => $a->expires_on->toFormattedDateString()]) : __('learning.expires', ['date' => $a->expires_on->toFormattedDateString()]) }}</span>@endif
        @else
            {{ $a->progress }}%@if ($a->due_on) · {{ __('learning.due', ['date' => $a->due_on->toFormattedDateString()]) }}@endif
        @endif
    </p>
</a>
