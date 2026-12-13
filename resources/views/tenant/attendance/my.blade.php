@php
    $fmt = fn ($dt) => $dt ? $dt->copy()->setTimezone($tz)->format('H:i') : '—';
    $hm = fn (int $m) => $m ? __('attendance.hours', ['h' => intdiv($m, 60), 'm' => $m % 60]) : '—';
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
@endphp
<x-layouts.tenant :title="__('attendance.my_title')">
    <x-ui.page-header :title="__('attendance.my_title')" :subtitle="__('attendance.times_in', ['tz' => $tz])" />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6">
            <p class="text-sm text-ink-muted">{{ $todayDate->translatedFormat('l, j F Y') }}</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('attendance.shift') }}: {{ $shift?->label() ?? __('attendance.no_shift') }}</p>
            <div class="mt-4 space-y-1 text-sm">
                @if ($today?->check_in_at)<p>{{ __('attendance.checked_in_at', ['time' => $fmt($today->check_in_at)]) }}</p>@endif
                @if ($today?->check_out_at)<p>{{ __('attendance.checked_out_at', ['time' => $fmt($today->check_out_at)]) }}</p>@endif
                @unless ($today?->check_in_at)<p class="text-ink-subtle">{{ __('attendance.not_checked_in') }}</p>@endunless
            </div>
            @error('action')<p class="mt-3 text-sm text-danger">{{ $message }}</p>@enderror
            @if (! $today?->check_out_at)
                @include('partials.punch-form', ['class' => 'mt-5', 'buttonClass' => 'btn-primary w-full py-3 text-base', 'label' => $today?->check_in_at ? __('attendance.check_out') : __('attendance.check_in')])
            @else
                <p class="mt-5 rounded-lg bg-success/5 px-3 py-2 text-sm text-success">{{ __('attendance.day_complete') }} {{ $hm($today->worked_minutes) }}</p>
            @endif
        </section>

        <section class="card p-6 lg:col-span-2">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">{{ $month->translatedFormat('F Y') }}</h2>
                <div class="flex gap-2">
                    <a href="?month={{ $prev }}" class="btn-secondary px-2.5 py-1.5" aria-label="{{ __('attendance.previous') }}"><i data-lucide="arrow-left" class="size-4"></i></a>
                    <a href="?month={{ $next }}" class="btn-secondary px-2.5 py-1.5" aria-label="{{ __('attendance.next') }}"><i data-lucide="arrow-right" class="size-4"></i></a>
                </div>
            </div>
            <dl class="mt-3 flex flex-wrap gap-4 text-xs">
                @foreach (['present', 'half_day', 'absent', 'on_leave', 'incomplete'] as $s)
                    <div><dt class="inline text-ink-subtle">{{ __('attendance.statuses.'.$s) }}:</dt> <dd class="inline font-semibold">{{ $summary[$s] ?? 0 }}</dd></div>
                @endforeach
            </dl>
            <div class="mt-4 grid grid-cols-7 gap-1 text-center text-xs" role="grid" aria-label="{{ $month->translatedFormat('F Y') }}">
                @foreach ([1, 2, 3, 4, 5, 6, 7] as $d)<div class="py-1 font-medium text-ink-subtle">{{ __('shifts.days.'.$d) }}</div>@endforeach
                @for ($i = 1; $i < $month->copy()->startOfMonth()->isoWeekday(); $i++)<div></div>@endfor
                @for ($day = $month->copy()->startOfMonth(); $day->lte($month->copy()->endOfMonth()); $day->addDay())
                    @php
                        $r = $records->get($day->toDateString());
                        $h = $holidays->get($day->toDateString());
                        $status = $r?->status ?? ($h ? 'holiday' : null);
                        $tone = match ($status) { 'present' => 'bg-success/10', 'absent' => 'bg-danger/10', 'half_day', 'incomplete' => 'bg-warning/10', 'on_leave' => 'bg-info/10', 'holiday', 'weekly_off' => 'bg-brand/10', default => 'bg-surface-sunken/50' };
                    @endphp
                    <div class="rounded-md p-1.5 {{ $tone }} {{ $day->isSameDay($todayDate) ? 'ring-2 ring-brand' : '' }}" title="{{ $h?->name ?? ($status ? __('attendance.statuses.'.$status) : '') }}">
                        <div class="font-medium">{{ $day->day }}</div>
                        <div class="truncate text-[10px] text-ink-muted">{{ $r?->check_in_at ? $fmt($r->check_in_at) : ($status ? __('attendance.statuses.'.$status) : '') }}</div>
                    </div>
                @endfor
            </div>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.date') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.in') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.out') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.worked') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium sm:table-cell">{{ __('attendance.late') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.status') }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($records->sortKeysDesc() as $date => $r)
                            <tr>
                                <td class="px-4 py-2">{{ $r->work_date->format('D d M') }}</td>
                                <td class="px-4 py-2 tabular-nums">{{ $fmt($r->check_in_at) }}</td>
                                <td class="px-4 py-2 tabular-nums">{{ $fmt($r->check_out_at) }}</td>
                                <td class="px-4 py-2">{{ $hm($r->worked_minutes) }}</td>
                                <td class="hidden px-4 py-2 sm:table-cell">{{ $r->late_minutes ? __('attendance.minutes', ['count' => $r->late_minutes]) : '—' }}</td>
                                <td class="px-4 py-2">@include('partials.attendance-status', ['status' => $r->status])</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-ink-subtle">{{ __('common.no_records') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('attendance.regularize') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('attendance.regularize_help') }}</p>
            <form method="POST" action="{{ route('tenant.attendance.regularize') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="work_date" type="date" :label="__('attendance.date')" :max="now()->toDateString()" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input name="check_in" type="time" :label="__('attendance.in')" required />
                    <x-ui.input name="check_out" type="time" :label="__('attendance.out')" required />
                </div>
                <x-ui.textarea name="reason" :label="__('attendance.reason')" rows="2" required />
                <button class="btn-secondary w-full">{{ __('attendance.send') }}</button>
            </form>
            @if ($regularizations->isNotEmpty())
                <h3 class="mt-6 text-sm font-semibold">{{ __('attendance.my_requests') }}</h3>
                <ul class="mt-2 space-y-2 text-sm">
                    @foreach ($regularizations as $reg)
                        <li class="flex items-center justify-between gap-2">
                            <span>{{ $reg->work_date->toDateString() }} <span class="text-xs text-ink-subtle">{{ substr($reg->check_in, 0, 5) }}–{{ substr($reg->check_out, 0, 5) }}</span></span>
                            <span class="flex items-center gap-2"><span class="badge bg-surface-sunken text-ink-muted">{{ __('attendance.reg_statuses.'.$reg->status) }}</span>
                                @if ($reg->status === 'pending')
                                    <form method="POST" action="{{ route('tenant.attendance.regularize.cancel', $reg->id) }}">@csrf<button class="text-xs text-danger hover:underline">{{ __('leave.cancel') }}</button></form>
                                @endif</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.tenant>
