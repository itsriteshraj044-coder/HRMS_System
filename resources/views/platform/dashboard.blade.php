<x-layouts.platform :title="__('platform.dashboard.title')">
    <x-ui.page-header :title="__('platform.dashboard.title')" :subtitle="__('platform.dashboard.subtitle')">
        @can('tenants.create')
            <x-slot:actions>
                <a href="{{ route('platform.onboarding.start') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('nav.onboard') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    @if ($health['debug'] && $health['environment'] === 'production')
        <p role="alert" class="rounded-lg border border-danger/30 bg-danger/5 px-4 py-3 text-sm text-danger">{{ __('platform.dashboard.debug_on') }}</p>
    @endif

    {{-- KPI row --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5">
            <p class="text-sm text-ink-muted">{{ __('platform.dashboard.workspaces') }}</p>
            <p class="mt-2 text-3xl font-semibold tabular-nums" data-testid="kpi-workspaces">{{ $summary['tenants_total'] }}</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('tenancy.status.active') }}: {{ $summary['tenants_by_status']['active'] }} · {{ __('tenancy.status.trial') }}: {{ $summary['tenants_by_status']['trial'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-ink-muted">{{ __('platform.dashboard.people') }}</p>
            <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $summary['people'] }}</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('platform.dashboard.members_active', ['count' => $summary['members_active']]) }} · {{ __('platform.dashboard.invited', ['count' => $summary['members_invited']]) }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-ink-muted">{{ __('platform.dashboard.trials_ending') }}</p>
            <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $summary['trials_ending_7d'] }}</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('tenancy.status.suspended') }}: {{ $summary['tenants_by_status']['suspended'] }} · {{ __('tenancy.status.expired') }}: {{ $summary['tenants_by_status']['expired'] }}</p>
        </div>
        <div class="card p-5">
            <p class="text-sm text-ink-muted">{{ __('platform.dashboard.staff') }}</p>
            <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $summary['platform_staff'] }}</p>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('platform.dashboard.staff_active') }}</p>
        </div>
    </div>

    @if ($commercial)
        @php $fmtList = fn (array $byCurrency) => $byCurrency === [] ? '—' : collect($byCurrency)->map(fn ($v, $c) => money($v, $c))->implode(' · '); @endphp
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('nav.commercial') }}">
            <div class="card p-5">
                <p class="text-sm text-ink-muted">{{ __('billing.kpi.mrr') }}</p>
                <p class="mt-2 text-xl font-semibold tabular-nums" data-testid="kpi-mrr">{{ $fmtList($commercial['mrr']) }}</p>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.kpi.arr') }}: {{ $fmtList($commercial['arr']) }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">{{ __('billing.kpi.outstanding') }}</p>
                <p class="mt-2 text-xl font-semibold tabular-nums">{{ $fmtList($commercial['outstanding']) }}</p>
                <p class="mt-1 text-xs {{ $commercial['overdue'] ? 'text-danger' : 'text-ink-subtle' }}">{{ __('billing.kpi.overdue') }}: {{ $commercial['overdue'] }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">{{ __('billing.kpi.renewals') }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $commercial['renewals_30d'] }}</p>
            </div>
            <div class="card p-5">
                <p class="text-sm text-ink-muted">{{ __('billing.kpi.collected') }}</p>
                <p class="mt-2 text-xl font-semibold tabular-nums">{{ $fmtList($commercial['collected_30d']) }}</p>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('billing.kpi.by_currency') }}</p>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Status breakdown --}}
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('platform.dashboard.by_status') }}</h2>
            @php $max = max(1, max($summary['tenants_by_status'])); @endphp
            <ul class="mt-4 space-y-3">
                @foreach ($summary['tenants_by_status'] as $status => $count)
                    <li>
                        <div class="flex justify-between text-sm"><span>{{ __('tenancy.status.'.$status) }}</span><span class="tabular-nums text-ink-muted">{{ $count }}</span></div>
                        <div class="mt-1 h-2 rounded-full bg-surface-sunken"><div class="h-2 rounded-full bg-brand" style="width: {{ round($count / $max * 100) }}%"></div></div>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Growth --}}
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('platform.dashboard.growth') }}</h2>
            @php $gmax = max(1, max(array_column($growth, 'total'))); @endphp
            <div class="mt-6 flex h-40 items-end gap-3" role="img" aria-label="{{ collect($growth)->map(fn ($g) => $g['label'].': '.$g['total'])->implode(', ') }}">
                @foreach ($growth as $g)
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <span class="text-xs tabular-nums text-ink-muted">{{ $g['total'] }}</span>
                        <div class="w-full rounded-t-md bg-brand/80" style="height: {{ max(2, round($g['total'] / $gmax * 120)) }}px"></div>
                        <span class="text-xs text-ink-subtle">{{ $g['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Attention --}}
        <section class="card p-6">
            <h2 class="font-semibold">{{ __('platform.dashboard.attention') }}</h2>
            <dl class="mt-4 space-y-3 text-sm">
                @foreach (['domains_pending', 'support_pending', 'failed_logins' => 'failed_logins_24h', 'lockouts' => 'lockouts_24h'] as $label => $key)
                    @php $label = is_int($label) ? $key : $label; @endphp
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">{{ __('platform.dashboard.'.$label) }}</dt>
                        <dd class="font-semibold tabular-nums {{ $summary[$key] > 0 ? 'text-warning' : '' }}">{{ $summary[$key] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">{{ __('platform.dashboard.recent') }}</h2>
                @can('tenants.view')<a href="{{ route('platform.tenants.index') }}" class="text-sm font-medium text-brand hover:underline">{{ __('platform.dashboard.view_all') }}</a>@endcan
            </div>
            @if ($recentTenants->isEmpty())
                <p class="mt-4 text-sm text-ink-subtle">{{ __('platform.dashboard.no_data') }}</p>
            @else
                <ul class="mt-4 divide-y divide-line">
                    @foreach ($recentTenants as $t)
                        <li class="flex items-center gap-3 py-2.5">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('platform.tenants.show', $t) }}" class="block truncate text-sm font-medium hover:text-brand">{{ $t->name }}</a>
                                <p class="text-xs text-ink-subtle">{{ $t->industry?->name ?? '—' }} · {{ $t->created_at->diffForHumans() }}</p>
                            </div>
                            <x-ui.tenant-status :status="$t->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('platform.dashboard.industries') }}</h2>
            @if ($industries === [])
                <p class="mt-4 text-sm text-ink-subtle">{{ __('platform.dashboard.no_data') }}</p>
            @else
                @php $imax = max(1, max(array_column($industries, 'total'))); @endphp
                <ul class="mt-4 space-y-3">
                    @foreach ($industries as $row)
                        <li>
                            <div class="flex justify-between text-sm"><span class="truncate">{{ $row['label'] }}</span><span class="tabular-nums text-ink-muted">{{ $row['total'] }}</span></div>
                            <div class="mt-1 h-2 rounded-full bg-surface-sunken"><div class="h-2 rounded-full bg-brand-secondary" style="width: {{ round($row['total'] / $imax * 100) }}%"></div></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6 lg:col-span-2">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">{{ __('platform.dashboard.activity') }}</h2>
                @can('audit.view')<a href="{{ route('platform.audit.index') }}" class="text-sm font-medium text-brand hover:underline">{{ __('platform.dashboard.view_all') }}</a>@endcan
            </div>
            <ul class="mt-4 divide-y divide-line">
                @forelse ($activity as $log)
                    <li class="flex items-center gap-3 py-2 text-sm">
                        <code class="flex-1 truncate text-xs">{{ $log->event }}</code>
                        <span class="text-xs text-ink-subtle">{{ __('audit.actors.'.($log->actor_type ?? 'system')) }}</span>
                        <time class="text-xs text-ink-subtle">{{ $log->created_at->diffForHumans() }}</time>
                    </li>
                @empty
                    <li class="py-2 text-sm text-ink-subtle">{{ __('platform.dashboard.no_data') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('platform.dashboard.health') }}</h2>
            <dl class="mt-4 space-y-2.5 text-sm">
                <div class="flex justify-between"><dt class="text-ink-muted">{{ __('platform.dashboard.db') }} ({{ $health['db_driver'] }})</dt><dd class="{{ $health['database'] ? 'text-success' : 'text-danger' }}">{{ $health['database'] ? __('platform.dashboard.ok') : __('platform.dashboard.down') }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-muted">{{ __('platform.dashboard.queue') }}</dt><dd class="tabular-nums">{{ $health['queue_pending'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-muted">{{ __('platform.dashboard.failed_jobs') }}</dt><dd class="tabular-nums {{ $health['queue_failed'] > 0 ? 'text-danger' : '' }}">{{ $health['queue_failed'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-muted">{{ __('platform.dashboard.version') }}</dt><dd>{{ $health['app_version'] }} · Laravel {{ $health['laravel'] }} · PHP {{ $health['php'] }}</dd></div>
            </dl>
        </section>
    </div>
</x-layouts.platform>
