<section class="card p-6 md:col-span-2">
    <div class="flex items-center justify-between">
        <h2 class="font-semibold">{{ __('dashboard.people.title') }}</h2>
        <a href="{{ route('tenant.employees.index') }}" class="text-sm font-medium text-brand hover:underline">{{ __('dashboard.people.view_all') }}</a>
    </div>
    <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-5">
        @foreach (['headcount', 'probation', 'notice', 'joiners', 'leavers'] as $k)
            <div><dt class="text-xs text-ink-subtle">{{ __('dashboard.people.'.$k) }}</dt><dd class="text-2xl font-semibold tabular-nums">{{ $data[$k] }}</dd></div>
        @endforeach
    </dl>
    @if ($data['byDepartment'])
        @php $max = max($data['byDepartment']); @endphp
        <h3 class="mt-6 text-sm font-medium text-ink-muted">{{ __('dashboard.people.by_department') }}</h3>
        <ul class="mt-2 space-y-2">
            @foreach ($data['byDepartment'] as $name => $count)
                <li>
                    <div class="flex justify-between text-sm"><span>{{ $name }}</span><span class="tabular-nums text-ink-muted">{{ $count }}</span></div>
                    <div class="mt-1 h-1.5 rounded-full bg-surface-sunken"><div class="h-1.5 rounded-full bg-brand" style="width: {{ round($count / max(1, $max) * 100) }}%"></div></div>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($data['upcomingBirthdays']->isNotEmpty())
        <h3 class="mt-6 text-sm font-medium text-ink-muted">{{ __('dashboard.people.birthdays') }}</h3>
        <ul class="mt-2 flex flex-wrap gap-3">
            @foreach ($data['upcomingBirthdays'] as $e)
                <li class="flex items-center gap-2 text-sm">@include('partials.employee-avatar', ['employee' => $e, 'size' => 'size-7']) {{ $e->display_name }} <span class="text-xs text-ink-subtle">{{ $e->date_of_birth->format('d M') }}</span></li>
            @endforeach
        </ul>
    @endif
</section>
