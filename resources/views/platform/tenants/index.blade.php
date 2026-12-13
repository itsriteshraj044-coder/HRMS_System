<x-layouts.platform :title="__('tenants.title')">
    <x-ui.page-header :title="__('tenants.title')" :subtitle="__('tenants.subtitle')">
        @can('tenants.create')
            <x-slot:actions>
                <a href="{{ route('platform.onboarding.start') }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('tenants.onboard') }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <form method="GET" class="flex flex-col gap-2 sm:flex-row" role="search">
        <label for="q" class="sr-only">{{ __('tenants.search') }}</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('tenants.search') }}" class="field sm:max-w-xs">
        <label for="status" class="sr-only">{{ __('tenants.columns.status') }}</label>
        <select id="status" name="status" class="field sm:w-44">
            <option value="">{{ __('tenants.all_statuses') }}</option>
            @foreach (\App\Enums\TenantStatus::cases() as $s)
                <option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <label for="industry" class="sr-only">{{ __('tenants.columns.industry') }}</label>
        <select id="industry" name="industry" class="field sm:w-56">
            <option value="">{{ __('tenants.all_industries') }}</option>
            @foreach ($industries as $i)
                <option value="{{ $i->id }}" @selected((int) ($filters['industry'] ?? 0) === $i->id)>{{ $i->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('tenants.filter') }}</button>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-b border-line bg-surface-sunken/60 text-xs uppercase tracking-wide text-ink-subtle">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('tenants.columns.workspace') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('tenants.columns.industry') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('tenants.columns.status') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-end font-medium sm:table-cell">{{ __('tenants.columns.members') }}</th>
                        <th scope="col" class="hidden px-4 py-3 text-start font-medium lg:table-cell">{{ __('tenants.columns.created') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($tenants as $t)
                        <tr class="hover:bg-surface-sunken/40">
                            <td class="px-4 py-3">
                                <a href="{{ route('platform.tenants.show', $t) }}" class="font-medium hover:text-brand">{{ $t->name }}</a>
                                <p class="text-xs text-ink-subtle">/{{ config('hrms.tenant_path_prefix') }}/{{ $t->slug }}</p>
                            </td>
                            <td class="hidden px-4 py-3 text-ink-muted md:table-cell">{{ $t->industry?->name ?? '—' }}</td>
                            <td class="px-4 py-3"><x-ui.tenant-status :status="$t->status" /></td>
                            <td class="hidden px-4 py-3 text-end tabular-nums sm:table-cell">{{ $t->members_count }}</td>
                            <td class="hidden px-4 py-3 text-ink-muted lg:table-cell">{{ $t->created_at->toFormattedDateString() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('tenants.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $tenants->links() }}
</x-layouts.platform>
