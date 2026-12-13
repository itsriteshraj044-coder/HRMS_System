<x-layouts.tenant :title="__('organization.title')">
    <x-ui.page-header :title="__('organization.title')" :subtitle="__('organization.subtitle')">
        @can('organization.manage')
            <x-slot:actions>
                @if ($policyAvailable)
                    <form method="POST" action="{{ route('tenant.organization.policy') }}">@csrf
                        <button class="btn-secondary" title="{{ __('organization.apply_policy_help') }}"><i data-lucide="layers" class="size-4"></i>{{ __('organization.apply_policy') }}</button>
                    </form>
                @endif
                <a href="{{ route('tenant.organization.create', $type) }}" class="btn-primary"><i data-lucide="plus" class="size-4"></i>{{ __('organization.new', ['type' => __('organization.singular.'.$type)]) }}</a>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <nav class="-mx-4 overflow-x-auto border-b border-line px-4 sm:mx-0 sm:px-0" aria-label="{{ __('organization.title') }}">
        <ul class="flex gap-1">
            @foreach ($types as $t)
                <li><a href="{{ route('tenant.organization.index', $t) }}" @if ($t === $type) aria-current="page" @endif
                       class="inline-block whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium {{ $t === $type ? 'border-brand text-brand' : 'border-transparent text-ink-muted hover:text-ink' }}">{{ __('organization.types.'.$t) }}</a></li>
            @endforeach
        </ul>
    </nav>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    @foreach ($columns as $col => $label)
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('organization.fields.'.$label) }}</th>
                    @endforeach
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('organization.employees') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('common.status') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($records as $r)
                        <tr>
                            @foreach ($columns as $col => $label)
                                <td class="px-4 py-3 {{ $loop->first ? 'font-medium' : '' }}">
                                    @if ($col === 'salary_band')
                                        {{ $r->currency && $r->min_salary_minor !== null ? money($r->min_salary_minor, $r->currency).' – '.money($r->max_salary_minor, $r->currency) : '—' }}
                                    @else
                                        {{ data_get($r, $col) ?? '—' }}
                                        @if ($loop->first && ($r->is_head_office ?? false))<span class="badge ms-1 bg-brand/10 text-brand">{{ __('organization.fields.is_head_office') }}</span>@endif
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-3 text-end tabular-nums">{{ $r->employees_count }}</td>
                            <td class="px-4 py-3"><span class="badge {{ $r->is_active ? 'bg-success/10 text-success' : 'bg-surface-sunken text-ink-muted' }}">{{ $r->is_active ? __('common.active') : __('common.inactive') }}</span></td>
                            <td class="px-4 py-3 text-end">
                                @can('organization.manage')
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('tenant.organization.edit', [$type, $r->id]) }}" class="text-sm font-medium text-brand hover:underline">{{ __('common.edit') }}</a>
                                        @if ($r->employees_count === 0)
                                            <form method="POST" action="{{ route('tenant.organization.destroy', [$type, $r->id]) }}">@csrf @method('DELETE')
                                                <button class="text-sm text-danger hover:underline">{{ __('common.delete') }}</button></form>
                                        @endif
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($columns) + 3 }}" class="px-4 py-10 text-center text-ink-subtle">{{ __('organization.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.tenant>
