<x-layouts.tenant :title="__('nav.dashboard')">
    <x-ui.page-header :title="__('dashboard.welcome', ['name' => $user->name])" :subtitle="__('dashboard.subtitle', ['company' => $tenant->name])">
        <x-slot:actions><a href="{{ route('tenant.dashboard.customize') }}" class="btn-secondary"><i data-lucide="settings-2" class="size-4"></i>{{ __('nav.customize_dashboard') }}</a></x-slot:actions>
    </x-ui.page-header>

    @if ($widgets)
        <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($widgets as $widget)
                @if (($widget['size'] ?? 'normal') === 'normal')
                    @include($widget['view'], ['data' => $widget['data']])
                @else
                    <div class="{{ $widget['size'] === 'full' ? 'md:col-span-2 xl:col-span-3' : 'md:col-span-2' }} [&>*]:h-full">@include($widget['view'], ['data' => $widget['data']])</div>
                @endif
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        <section class="card p-6">
            <h2 class="text-sm font-medium text-ink-muted">{{ __('dashboard.your_roles') }}</h2>
            <ul class="mt-3 flex flex-wrap gap-2">
                @foreach ($membership->roles as $role)
                    <li class="badge bg-brand/10 text-brand">{{ $role->name }}</li>
                @endforeach
            </ul>
        </section>

        <section class="card p-6">
            <h2 class="text-sm font-medium text-ink-muted">{{ __('dashboard.security') }}</h2>
            <p class="mt-3 flex items-start gap-2 text-sm">
                @if ($user->hasMfaEnabled())
                    <i data-lucide="shield-check" class="mt-0.5 size-4 shrink-0 text-success"></i>{{ __('dashboard.mfa_on') }}
                @else
                    <i data-lucide="circle-alert" class="mt-0.5 size-4 shrink-0 text-warning"></i>{{ __('dashboard.mfa_off') }}
                @endif
            </p>
            <a href="{{ route('tenant.account.security') }}" class="mt-4 inline-flex text-sm font-medium text-brand hover:underline">{{ __('dashboard.review_security') }}</a>
        </section>

        @if ($memberCounts !== null)
            <section class="card p-6">
                <h2 class="text-sm font-medium text-ink-muted">{{ __('dashboard.members') }}</h2>
                <dl class="mt-3 grid grid-cols-3 gap-2">
                    @foreach (['active', 'invited', 'suspended'] as $s)
                        <div>
                            <dt class="text-xs text-ink-subtle">{{ __('dashboard.members_'.$s) }}</dt>
                            <dd class="text-2xl font-semibold tabular-nums">{{ $memberCounts[$s] ?? 0 }}</dd>
                        </div>
                    @endforeach
                </dl>
                <a href="{{ route('tenant.members.index') }}" class="mt-4 inline-flex text-sm font-medium text-brand hover:underline">{{ __('dashboard.manage_members') }}</a>
            </section>
        @endif
    </div>

    <section class="card p-6">
        <h2 class="font-semibold">{{ __('dashboard.modules') }}</h2>
        <p class="mt-1 text-sm text-ink-muted">{{ __('dashboard.modules_help') }}</p>
        <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($modules as $module)
                <li class="flex items-center gap-3 rounded-lg border border-line px-4 py-3">
                    <i data-lucide="blocks" class="size-4 text-ink-subtle"></i>
                    <span class="flex-1 text-sm">{{ data_get($tenant->branding?->module_labels, $module->key) ?? $module->name }}</span>
                    @if ($module->is_available)
                        <span class="badge bg-success/10 text-success">{{ __('dashboard.live') }}</span>
                    @else
                        <span class="badge bg-surface-sunken text-ink-subtle">{{ __('dashboard.coming_soon') }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.tenant>
