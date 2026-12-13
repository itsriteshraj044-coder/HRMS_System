@php
    $r = fn ($k) => __('payroll.rule_packs.'.$k);
    $rules = $pack->rules ?? [];
    $tax = $rules['income_tax'] ?? [];
    $pt = $rules['professional_tax'] ?? [];
@endphp
<x-layouts.tenant :title="$pack->name">
    <x-ui.page-header :title="$pack->name" :subtitle="$pack->currency.($pack->country_code ? ' · '.$pack->country_code : '')">
        <x-slot:actions><a href="{{ route('tenant.payroll.rule-packs') }}" class="btn-secondary">{{ $r('title') }}</a></x-slot:actions>
    </x-ui.page-header>
    <p class="card border-warning/40 bg-warning/5 p-4 text-sm">{{ $r('disclaimer') }}</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('tenant.payroll.rule-packs.update', $pack->id) }}" class="space-y-6 lg:col-span-2" novalidate
              x-data="{
                  taxSlabs: @js(array_values($tax['slabs'] ?? [])),
                  contribs: @js(array_values($rules['contributions'] ?? [])),
                  ptSlabs: @js(array_values($pt['slabs'] ?? [])),
              }">@csrf @method('PUT')
            <section class="card grid gap-3 p-6 sm:grid-cols-3">
                <div class="sm:col-span-3"><x-ui.input name="name" :label="$r('fields.name')" :value="$pack->name" required /></div>
                <x-ui.input name="effective_from" type="date" :label="$r('fields.effective_from')" :value="$pack->effective_from->toDateString()" required />
                <x-ui.select name="status" :label="$r('fields.status')" :options="__('payroll.rule_packs.statuses')" :value="$pack->status" />
                <div class="sm:col-span-3"><x-ui.textarea name="notes" :label="$r('fields.notes')" :value="$pack->notes" rows="2" /></div>
            </section>

            <section class="card space-y-3 p-6">
                <h2 class="font-semibold">{{ $r('income_tax') }}</h2>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tax[enabled]" value="1" @checked($tax['enabled'] ?? false) class="accent-[var(--brand-primary)]"> {{ $r('tax_enabled') }}</label>
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-ui.input name="tax[name]" :label="$r('tax_name')" :value="$tax['name'] ?? null" />
                    <x-ui.input name="tax[standard_deduction]" inputmode="decimal" :label="$r('standard_deduction')" :value="$tax['standard_deduction'] ?? null" />
                    <x-ui.input name="tax[cess_percent]" inputmode="decimal" :label="$r('cess_percent')" :value="$tax['cess_percent'] ?? null" />
                    <x-ui.input name="tax[rebate_limit]" inputmode="decimal" :label="$r('rebate_limit')" :value="$tax['rebate_limit'] ?? null" />
                    <x-ui.input name="tax[rebate_max]" inputmode="decimal" :label="$r('rebate_max')" :value="$tax['rebate_max'] ?? null" />
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tax[deduct_employee_contributions]" value="1" @checked($tax['deduct_employee_contributions'] ?? false) class="accent-[var(--brand-primary)]"> {{ $r('deduct_contributions') }}</label>
                <h3 class="text-sm font-medium">{{ $r('slabs') }}</h3>
                <template x-for="(s, i) in taxSlabs" :key="i">
                    <div class="grid grid-cols-5 gap-2">
                        <input :name="`tax[slabs][${i}][upto]`" x-model="s.upto" inputmode="decimal" class="field col-span-2" placeholder="{{ $r('upto') }}" aria-label="{{ $r('upto') }}">
                        <input :name="`tax[slabs][${i}][rate_percent]`" x-model="s.rate_percent" inputmode="decimal" class="field col-span-2" placeholder="{{ $r('rate') }}" aria-label="{{ $r('rate') }}">
                        <button type="button" class="text-sm text-danger" x-on:click="taxSlabs.splice(i, 1)">{{ $r('remove') }}</button>
                    </div>
                </template>
                <button type="button" class="btn-secondary px-3 py-1.5 text-xs" x-on:click="taxSlabs.push({ upto: '', rate_percent: '' })">{{ $r('add_slab') }}</button>
            </section>

            <section class="card space-y-3 p-6">
                <h2 class="font-semibold">{{ $r('contributions') }}</h2>
                <template x-for="(c, i) in contribs" :key="i">
                    <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-4">
                        <input :name="`contributions[${i}][code]`" x-model="c.code" class="field" placeholder="{{ $r('code') }}" aria-label="{{ $r('code') }}">
                        <input :name="`contributions[${i}][name]`" x-model="c.name" class="field sm:col-span-2" placeholder="{{ $r('label') }}" aria-label="{{ $r('label') }}">
                        <select :name="`contributions[${i}][base]`" x-model="c.base" class="field" aria-label="{{ $r('base') }}">@foreach (__('payroll.rule_packs.bases') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <input :name="`contributions[${i}][employee_percent]`" x-model="c.employee_percent" inputmode="decimal" class="field" placeholder="{{ $r('employee_percent') }}" aria-label="{{ $r('employee_percent') }}">
                        <input :name="`contributions[${i}][employer_percent]`" x-model="c.employer_percent" inputmode="decimal" class="field" placeholder="{{ $r('employer_percent') }}" aria-label="{{ $r('employer_percent') }}">
                        <input :name="`contributions[${i}][base_ceiling]`" x-model="c.base_ceiling" inputmode="decimal" class="field" placeholder="{{ $r('base_ceiling') }}" aria-label="{{ $r('base_ceiling') }}">
                        <input :name="`contributions[${i}][gross_limit]`" x-model="c.gross_limit" inputmode="decimal" class="field" placeholder="{{ $r('gross_limit') }}" aria-label="{{ $r('gross_limit') }}">
                        <button type="button" class="text-start text-sm text-danger" x-on:click="contribs.splice(i, 1)">{{ $r('remove') }}</button>
                    </div>
                </template>
                <button type="button" class="btn-secondary px-3 py-1.5 text-xs" x-on:click="contribs.push({ code: '', name: '', base: 'basic', employee_percent: '', employer_percent: '', base_ceiling: '', gross_limit: '' })">{{ $r('add_contribution') }}</button>
            </section>

            <section class="card space-y-3 p-6">
                <h2 class="font-semibold">{{ $r('pt') }}</h2>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pt[enabled]" value="1" @checked($pt['enabled'] ?? false) class="accent-[var(--brand-primary)]"> {{ $r('pt_enabled') }}</label>
                <x-ui.input name="pt[name]" :label="$r('tax_name')" :value="$pt['name'] ?? null" />
                <template x-for="(s, i) in ptSlabs" :key="i">
                    <div class="grid grid-cols-5 gap-2">
                        <input :name="`pt[slabs][${i}][upto]`" x-model="s.upto" inputmode="decimal" class="field col-span-2" placeholder="{{ $r('upto') }}" aria-label="{{ $r('upto') }}">
                        <input :name="`pt[slabs][${i}][amount]`" x-model="s.amount" inputmode="decimal" class="field col-span-2" placeholder="{{ $r('amount') }}" aria-label="{{ $r('amount') }}">
                        <button type="button" class="text-sm text-danger" x-on:click="ptSlabs.splice(i, 1)">{{ $r('remove') }}</button>
                    </div>
                </template>
                <button type="button" class="btn-secondary px-3 py-1.5 text-xs" x-on:click="ptSlabs.push({ upto: '', amount: '' })">{{ $r('add_slab') }}</button>
            </section>

            @if ($errors->any())<ul class="card space-y-1 p-4 text-sm text-danger">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
            <button class="btn-primary">{{ $r('save') }}</button>
        </form>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ $r('preview') }}</h2>
            <form method="POST" action="{{ route('tenant.payroll.rule-packs.preview', $pack->id) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-ui.input name="basic" inputmode="decimal" :label="$r('preview_basic')" :value="old('basic')" required />
                <x-ui.input name="gross" inputmode="decimal" :label="$r('preview_gross')" :value="old('gross')" required />
                <button class="btn-secondary w-full">{{ $r('preview_run') }}</button>
            </form>
            @if (is_array($preview))
                <ul class="mt-4 divide-y divide-line text-sm">
                    @forelse ($preview as $l)
                        <li class="flex justify-between py-1.5"><span>{{ $l['name'] }} <span class="text-xs text-ink-subtle">({{ __('payroll.types.'.$l['type']) }})</span></span><span class="tabular-nums">{{ $l['amount'] }}</span></li>
                    @empty
                        <li class="py-1.5 text-ink-subtle">{{ $r('preview_empty') }}</li>
                    @endforelse
                </ul>
            @endif
        </section>
    </div>
</x-layouts.tenant>
