<x-layouts.tenant :title="__('attendance.approvals_title')">
    <x-ui.page-header :title="__('attendance.approvals_title')" :subtitle="__('attendance.approvals_subtitle')" />
    <div class="space-y-3">
        @forelse ($pending as $reg)
            <article class="card flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-3">
                    @include('partials.employee-avatar', ['employee' => $reg->employee])
                    <div>
                        <p class="font-medium">{{ $reg->employee->display_name }} <span class="text-xs text-ink-subtle">{{ $reg->employee->employee_code }}</span></p>
                        <p class="text-sm">{{ $reg->work_date->format('D d M Y') }} · {{ substr($reg->check_in, 0, 5) }}–{{ substr($reg->check_out, 0, 5) }}</p>
                        <p class="text-sm text-ink-muted">{{ $reg->reason }}</p>
                        <p class="text-xs text-ink-subtle">{{ __('attendance.requested') }} {{ $reg->created_at->diffForHumans() }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('tenant.attendance.decide', $reg->id) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">@csrf
                    <label for="note-{{ $reg->id }}" class="sr-only">{{ __('attendance.decision_note') }}</label>
                    <input id="note-{{ $reg->id }}" name="note" placeholder="{{ __('attendance.decision_note') }}" class="field sm:w-56">
                    <button name="decision" value="approve" class="btn-primary">{{ __('attendance.approve') }}</button>
                    <button name="decision" value="reject" class="btn-secondary">{{ __('attendance.reject') }}</button>
                </form>
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('attendance.no_pending') }}</p>
        @endforelse
    </div>
    {{ $pending->links() }}
</x-layouts.tenant>
