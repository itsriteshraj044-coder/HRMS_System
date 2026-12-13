<x-layouts.tenant :title="__('leave.approvals_title')">
    <x-ui.page-header :title="__('leave.approvals_title')" :subtitle="__('leave.approvals_subtitle')" />
    <div class="space-y-3">
        @forelse ($pending as $r)
            @php $available = $leave->available($r->employee, $r->leaveType, $r->balance_year, $r->start_date, $r->id); @endphp
            <article class="card flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-3">
                    @include('partials.employee-avatar', ['employee' => $r->employee])
                    <div>
                        <p class="font-medium">{{ $r->employee->display_name }} <span class="text-xs text-ink-subtle">{{ $r->employee->employee_code }}</span></p>
                        <p class="text-sm"><span class="inline-block size-2 rounded-full" style="background: {{ $r->leaveType->color }}"></span> {{ $r->leaveType->name }} ·
                            {{ $r->start_date->format('D d M') }}{{ $r->start_half ? ' ½' : '' }} – {{ $r->end_date->format('D d M Y') }}{{ $r->end_half ? ' ½' : '' }} · {{ __('leave.days_count', ['count' => $r->days]) }}</p>
                        @if ($r->reason)<p class="text-sm text-ink-muted">{{ $r->reason }}</p>@endif
                        @if ($available !== null)<p class="text-xs text-ink-subtle">{{ __('leave.balance_after', ['value' => bcsub($available, (string) $r->days, 1)]) }}</p>@endif
                    </div>
                </div>
                @if (isset($inWorkflow[$r->id]))
                    <a href="{{ route('tenant.workflows.show', $inWorkflow[$r->id]) }}" class="btn-secondary">{{ __('workflows.open_in_inbox') }}</a>
                @else
                    <form method="POST" action="{{ route('tenant.leave.decide', $r) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">@csrf
                        <label for="note-{{ $r->id }}" class="sr-only">{{ __('leave.note') }}</label>
                        <input id="note-{{ $r->id }}" name="note" placeholder="{{ __('leave.note') }}" class="field sm:w-56">
                        <button name="decision" value="approve" class="btn-primary">{{ __('leave.approve') }}</button>
                        <button name="decision" value="reject" class="btn-secondary">{{ __('leave.reject') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('leave.no_pending') }}</p>
        @endforelse
    </div>
    {{ $pending->links() }}
</x-layouts.tenant>
