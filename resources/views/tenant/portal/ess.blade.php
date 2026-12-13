@php $tz = app(\App\Support\Tenancy\TenantContext::class)->get()->timezone; @endphp
<x-layouts.tenant :title="__('portal.ess_title')">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            @include('partials.employee-avatar', ['employee' => $me, 'size' => 'size-14'])
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">{{ __('portal.hello', ['name' => $me->first_name]) }}</h1>
                <p class="text-sm text-ink-muted">{{ collect([$me->designation?->name, $me->department?->name, $me->manager ? '→ '.$me->manager->display_name : null])->filter()->implode(' · ') }}</p>
            </div>
        </div>
        @can('ess.update_profile')<a href="{{ route('tenant.ess.contact') }}" class="btn-secondary">{{ __('portal.update_contact') }}</a>@endcan
    </div>

    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        @if ($attendanceOn)
            <section class="card p-5">
                <h2 class="font-semibold">{{ __('portal.today') }}</h2>
                <p class="mt-2 text-sm text-ink-muted">
                    @if ($today?->check_out_at) {{ __('portal.checked_out', ['time' => $today->check_out_at->setTimezone($tz)->format('H:i')]) }}
                    @elseif ($today?->check_in_at) {{ __('portal.checked_in', ['time' => $today->check_in_at->setTimezone($tz)->format('H:i')]) }}
                    @else {{ __('portal.not_checked_in') }} @endif
                </p>
                @include('partials.punch-form', ['class' => 'mt-3', 'icon' => 'clock', 'label' => __('portal.punch')])
            </section>
        @endif

        @if ($balances)
            <section class="card p-5">
                <h2 class="font-semibold">{{ __('portal.leave_balance') }}</h2>
                <dl class="mt-3 space-y-1 text-sm">
                    @foreach ($balances as $b)
                        <div class="flex justify-between"><dt class="text-ink-muted">{{ $b['type'] }}</dt><dd class="font-medium tabular-nums">{{ $b['available'] === null ? __('portal.unlimited') : __('portal.days', ['count' => rtrim(rtrim((string) $b['available'], '0'), '.') ?: '0']) }}</dd></div>
                    @endforeach
                </dl>
                <a href="{{ route('tenant.leave.my') }}" class="mt-3 inline-block text-sm text-brand hover:underline">{{ __('nav.my_leave') }} →</a>
            </section>
        @endif

        <section class="card p-5">
            <h2 class="font-semibold">{{ __('portal.todo_title') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse ($todo as $t)
                    <li><a href="{{ $t['url'] }}" class="text-brand hover:underline">{{ $t['label'] }}</a></li>
                @empty
                    <li class="text-ink-subtle">{{ __('portal.nothing_todo') }}</li>
                @endforelse
            </ul>
            @if ($pending['leave'] || $pending['workflow'])
                <h3 class="mt-4 text-sm font-medium">{{ __('portal.pending') }}</h3>
                <ul class="mt-1 space-y-1 text-sm text-ink-muted">
                    @if ($pending['leave'])<li>{{ __('portal.pending_leave', ['count' => $pending['leave']]) }}</li>@endif
                    @if ($pending['workflow'])<li><a href="{{ route('tenant.workflows.inbox') }}" class="hover:underline">{{ __('portal.pending_workflow', ['count' => $pending['workflow']]) }}</a></li>@endif
                </ul>
            @endif
        </section>

        @if ($payslip)
            <section class="card p-5">
                <h2 class="font-semibold">{{ __('portal.latest_payslip') }}</h2>
                <p class="mt-2 text-sm text-ink-muted">{{ $payslip->run->period }}</p>
                <p class="text-lg font-semibold">{{ __('portal.net_pay', ['amount' => money($payslip->net_minor, $payslip->currency)]) }}</p>
                <a href="{{ route('tenant.payslips.my') }}" class="mt-2 inline-block text-sm text-brand hover:underline">{{ __('nav.my_payslips') }} →</a>
            </section>
        @endif
    </div>

    <section aria-labelledby="ql-h">
        <h2 id="ql-h" class="mb-3 font-semibold">{{ __('portal.quick_links') }}</h2>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($links as $l)
                <a href="{{ $l['url'] }}" class="card flex flex-col items-center gap-2 p-4 text-center text-sm transition hover:border-brand">
                    <i data-lucide="{{ $l['icon'] }}" class="size-5 text-brand"></i>{{ $l['label'] }}
                </a>
            @endforeach
        </div>
    </section>
</x-layouts.tenant>
