<x-layouts.tenant :title="__('payroll.components.title')">
    <x-ui.page-header :title="__('payroll.components.title')" :subtitle="__('payroll.components.subtitle')" />
    <p class="text-xs text-ink-subtle">{{ __('payroll.disclaimer') }}</p>
    @php
        $t = fn ($k) => __('payroll.components.'.$k);
        $form = function ($c = null) use ($t) {
            $id = $c?->id ?? 'new';
            $v = fn ($k, $d = null) => $c ? $c->{$k} : $d;
            $pct = $c && $c->percent_bp ? rtrim(rtrim(bcdiv((string) $c->percent_bp, '100', 2), '0'), '.') : '';
            return view('tenant.payroll._component-fields', compact('id', 'v', 't', 'pct'))->render();
        };
    @endphp
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ $t('name') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ $t('type') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ $t('calculation') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($components as $c)
                        <tr x-data="{ open: false }" class="align-top {{ $c->is_active ? '' : 'opacity-60' }}">
                            <td class="px-4 py-3"><p class="font-medium">{{ $c->name }} @if ($c->is_basic)<span class="badge bg-brand/10 text-brand">{{ $t('basic') }}</span>@endif</p><p class="text-xs text-ink-subtle">{{ $c->code }}</p></td>
                            <td class="px-4 py-3">{{ __('payroll.types.'.$c->type) }}</td>
                            <td class="px-4 py-3">{{ __('payroll.calculations.'.$c->calculation) }}{{ $c->percent_bp ? ' · '.rtrim(rtrim(bcdiv((string) $c->percent_bp, '100', 2), '0'), '.').'%' : '' }}</td>
                            <td class="px-4 py-3 text-end">
                                <button type="button" class="text-sm font-medium text-brand hover:underline" x-on:click="open = ! open">{{ __('common.edit') }}</button>
                                <form x-show="open" x-cloak method="POST" action="{{ route('tenant.payroll.components.update', $c->id) }}" class="mt-3 text-start" novalidate>@csrf @method('PUT')
                                    {!! $form($c) !!}
                                    <button class="btn-primary mt-3">{{ __('common.save') }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-ink-subtle">{{ $t('empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <section class="card p-6">
        <h2 class="font-semibold">{{ $t('new') }}</h2>
        <form method="POST" action="{{ route('tenant.payroll.components.store') }}" class="mt-4" novalidate>@csrf
            {!! $form(null) !!}
            <button class="btn-primary mt-4">{{ __('common.create') }}</button>
        </form>
    </section>
</x-layouts.tenant>
