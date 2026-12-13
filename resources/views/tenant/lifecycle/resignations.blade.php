<x-layouts.tenant :title="__('lifecycle.resignations_title')">
    <x-ui.page-header :title="__('lifecycle.resignations_title')" />
    <div class="space-y-3">
        @forelse ($resignations as $r)
            <article class="card p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-3">
                        @include('partials.employee-avatar', ['employee' => $r->employee])
                        <div>
                            <p class="font-medium">{{ $r->employee->display_name }}</p>
                            <p class="text-xs text-ink-subtle">{{ $r->submitted_on->toDateString() }} · {{ __('lifecycle.last_day') }}: {{ $r->requested_last_day->toDateString() }}
                                @if ($r->approved_last_day) · {{ __('lifecycle.approved_last_day') }}: {{ $r->approved_last_day->toDateString() }}@endif</p>
                        </div>
                    </div>
                    @include('partials.claim-status', ['status' => $r->status === 'accepted' ? 'approved' : $r->status, 'label' => __('lifecycle.statuses.'.$r->status)])
                </div>
                <p class="mt-2 whitespace-pre-line text-sm text-ink-muted">{{ $r->reason }}</p>
                @if ($r->decision_note)<p class="mt-1 text-xs text-ink-subtle">{{ $r->decision_note }}</p>@endif
                @if ($r->status === 'pending')
                    @can('offboarding.manage')
                        <form method="POST" action="{{ route('tenant.lifecycle.resignations.decide', $r->id) }}" class="mt-3 grid gap-2 sm:grid-cols-4" novalidate>@csrf
                            <input name="approved_last_day" type="date" value="{{ $r->requested_last_day->toDateString() }}" class="field" aria-label="{{ __('lifecycle.approved_last_day') }}" title="{{ __('lifecycle.approved_last_day') }}">
                            <input name="note" placeholder="{{ __('lifecycle.note') }}" class="field" aria-label="{{ __('lifecycle.note') }}">
                            <button name="decision" value="accept" class="btn-primary">{{ __('lifecycle.accept') }}</button>
                            <button name="decision" value="reject" class="btn-secondary">{{ __('lifecycle.reject') }}</button>
                        </form>
                    @endcan
                @elseif ($r->status === 'accepted')
                    <a href="{{ route('tenant.lifecycle.exit', $r->employee) }}" class="mt-3 inline-block text-sm font-medium text-brand hover:underline">{{ __('lifecycle.exit') }} →</a>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('lifecycle.empty') }}</p>
        @endforelse
    </div>
    {{ $resignations->links() }}
</x-layouts.tenant>
