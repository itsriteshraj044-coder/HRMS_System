@php
    $tz = app(\App\Services\Time\WorkCalendar::class)->timezone($data['employee']);
    $att = $data['attendance'];
@endphp
<section class="card p-6">
    <h2 class="font-semibold">{{ __('dashboard.my_day.title') }}</h2>
    @if ($data['canPunch'])
        <p class="mt-1 text-xs text-ink-subtle">{{ __('attendance.shift') }}: {{ $data['shift']?->label() ?? __('attendance.no_shift') }}</p>
        @if (! empty($data['holiday']))<p class="mt-2 text-sm text-brand">{{ __('attendance.holiday_today', ['name' => $data['holiday']->name]) }}</p>@endif
        <p class="mt-3 text-sm">
            @if ($att?->check_out_at) {{ __('attendance.day_complete') }}
            @elseif ($att?->check_in_at) {{ __('attendance.checked_in_at', ['time' => $att->check_in_at->copy()->setTimezone($tz)->format('H:i')]) }}
            @else {{ __('attendance.not_checked_in') }} @endif
        </p>
        @unless ($att?->check_out_at)
            @include('partials.punch-form', ['class' => 'mt-3', 'buttonClass' => 'btn-primary w-full', 'label' => $att?->check_in_at ? __('attendance.check_out') : __('attendance.check_in')])
        @endunless
    @endif
    @if ($data['balances']->isNotEmpty())
        <h3 class="mt-5 text-sm font-medium text-ink-muted">{{ __('dashboard.my_day.leave') }}</h3>
        <ul class="mt-2 grid grid-cols-2 gap-2">
            @foreach ($data['balances'] as $b)
                <li class="rounded-lg border border-line px-3 py-2"><p class="text-xs text-ink-subtle">{{ $b['type']->name }}</p><p class="text-lg font-semibold tabular-nums">{{ $b['available'] }}</p></li>
            @endforeach
        </ul>
        @can('leave.apply')<a href="{{ route('tenant.leave.my') }}" class="mt-3 inline-flex text-sm font-medium text-brand hover:underline">{{ __('leave.apply') }}</a>@endcan
    @endif
</section>
