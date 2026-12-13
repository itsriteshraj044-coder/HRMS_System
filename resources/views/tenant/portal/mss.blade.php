<x-layouts.tenant :title="__('portal.mss_title')">
    <x-ui.page-header :title="__('portal.mss_title')" :subtitle="__('portal.members', ['count' => $team->count()])" />

    @if ($approvals)
        <section aria-labelledby="ap-h">
            <h2 id="ap-h" class="mb-3 font-semibold">{{ __('portal.approvals') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($approvals as $key => [$count, $url])
                    <a href="{{ $url }}" class="card p-4 transition hover:border-brand">
                        <p class="text-xs text-ink-muted">{{ __('portal.approval_types.'.$key) }}</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums {{ $count ? 'text-warning' : '' }}">{{ $count }}</p>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="tt-h">
            <h2 id="tt-h" class="p-4 font-semibold">{{ __('portal.team_today') }}</h2>
            <ul class="divide-y divide-line">
                @forelse ($team as $e)
                    @php $state = in_array($e->id, $onLeave, true) ? 'leave' : (in_array($e->id, $present, true) ? 'present' : 'unknown'); @endphp
                    <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                        <a href="{{ route('tenant.employees.show', $e) }}" class="flex items-center gap-3 hover:text-brand">
                            @include('partials.employee-avatar', ['employee' => $e, 'size' => 'size-8'])
                            <span><span class="font-medium">{{ $e->display_name }}</span><span class="block text-xs text-ink-subtle">{{ $e->designation?->name }}</span></span>
                        </a>
                        @if ($attendanceOn || $leaveOn)
                            <span class="badge {{ $state === 'present' ? 'bg-success/10 text-success' : ($state === 'leave' ? 'bg-warning/10 text-warning' : 'bg-surface-sunken text-ink-muted') }}">{{ __('portal.status.'.$state) }}</span>
                        @endif
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-ink-subtle">{{ __('portal.no_team') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="card h-fit p-5" aria-labelledby="pb-h">
            <h2 id="pb-h" class="font-semibold">{{ __('portal.probation_ending') }}</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse ($probation as $e)
                    <li class="flex justify-between"><a href="{{ route('tenant.employees.show', $e) }}" class="text-brand hover:underline">{{ $e->display_name }}</a><span class="text-ink-muted">{{ $e->probation_end_date->toFormattedDateString() }}</span></li>
                @empty
                    <li class="text-ink-subtle">—</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.tenant>
