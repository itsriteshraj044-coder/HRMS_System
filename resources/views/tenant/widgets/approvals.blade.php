<section class="card p-6">
    <h2 class="font-semibold">{{ __('dashboard.approvals.title') }}</h2>
    <ul class="mt-4 space-y-2 text-sm">
        @isset($data['counts']['leave'])
            <li class="flex items-center justify-between"><a href="{{ route('tenant.leave.approvals') }}" class="text-brand hover:underline">{{ __('nav.leave_approvals') }}</a><span class="badge {{ $data['counts']['leave'] ? 'bg-warning/10 text-warning' : 'bg-surface-sunken text-ink-muted' }}">{{ $data['counts']['leave'] }}</span></li>
        @endisset
        @isset($data['counts']['regularization'])
            <li class="flex items-center justify-between"><a href="{{ route('tenant.attendance.approvals') }}" class="text-brand hover:underline">{{ __('nav.attendance_approvals') }}</a><span class="badge {{ $data['counts']['regularization'] ? 'bg-warning/10 text-warning' : 'bg-surface-sunken text-ink-muted' }}">{{ $data['counts']['regularization'] }}</span></li>
        @endisset
    </ul>
    @if (count($data['onLeaveToday']))
        <h3 class="mt-5 text-sm font-medium text-ink-muted">{{ __('leave.on_leave_today') }}</h3>
        <ul class="mt-2 space-y-1.5 text-sm">
            @foreach ($data['onLeaveToday'] as $r)
                <li class="flex items-center gap-2">@include('partials.employee-avatar', ['employee' => $r->employee, 'size' => 'size-6']) {{ $r->employee->display_name }} <span class="text-xs text-ink-subtle">{{ $r->leaveType->name }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
