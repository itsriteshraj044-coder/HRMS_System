@php
    $locked = $settlement && $settlement->status !== 'draft';
    $rows = collect($prefill)->values()->map(fn ($i) => ['label' => $i['label'], 'type' => $i['type'], 'amount' => money_input((int) $i['amount_minor'], $currency)])->all();
@endphp
<x-layouts.tenant :title="__('lifecycle.exit_title', ['name' => $employee->display_name])">
    <x-ui.page-header :title="__('lifecycle.exit_title', ['name' => $employee->display_name])" :subtitle="$employee->employee_code.' · '.__('employees.statuses.'.$employee->status)">
        <x-slot:actions><a href="{{ route('tenant.employees.show', $employee) }}" class="btn-secondary">{{ __('lifecycle.employee') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- Settlement --}}
        <section class="card p-6 lg:col-span-3" aria-labelledby="fs-h">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="fs-h" class="font-semibold">{{ __('lifecycle.settlement.title') }}</h2>
                @if ($settlement)@include('partials.claim-status', ['status' => $settlement->status === 'draft' ? 'pending' : $settlement->status, 'label' => __('lifecycle.settlement.statuses.'.$settlement->status)])@endif
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('lifecycle.settlement.help') }}</p>

            @if ($locked)
                <table class="mt-4 w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @foreach ($settlement->items as $i)
                            <tr><td class="py-2">{{ $i['label'] }}</td><td class="py-2 text-end tabular-nums {{ $i['type'] === 'deduction' ? 'text-danger' : '' }}">{{ $i['type'] === 'deduction' ? '−' : '' }}{{ money((int) $i['amount_minor'], $settlement->currency) }}</td></tr>
                        @endforeach
                        <tr class="font-semibold"><td class="py-2">{{ __('lifecycle.settlement.net') }}</td><td class="py-2 text-end tabular-nums">{{ money($settlement->net_minor, $settlement->currency) }}</td></tr>
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-ink-subtle">{{ __('lifecycle.settlement.last_working_day') }}: {{ $settlement->last_working_day->toDateString() }}@if ($settlement->notes) · {{ $settlement->notes }}@endif</p>
                @can('offboarding.manage')
                    @if ($settlement->status === 'approved')
                        <form method="POST" action="{{ route('tenant.lifecycle.settlements.action', $settlement->id) }}" class="mt-4">@csrf<button name="action" value="paid" class="btn-primary">{{ __('lifecycle.settlement.paid') }}</button></form>
                    @endif
                @endcan
            @else
                @can('offboarding.manage')
                    <form method="POST" action="{{ route('tenant.lifecycle.exit.settlement', $employee) }}" class="mt-4 space-y-3" novalidate
                          x-data="{ rows: @js($rows), add() { this.rows.push({ label: '', type: 'earning', amount: '' }) }, remove(i) { this.rows.splice(i, 1) },
                                    get net() { return this.rows.reduce((s, r) => s + (r.type === 'deduction' ? -1 : 1) * (parseFloat(r.amount) || 0), 0).toFixed(2) } }">@csrf
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-ui.input name="last_working_day" type="date" :label="__('lifecycle.settlement.last_working_day')" :value="$lastDay->toDateString()" required />
                            <x-ui.input name="currency" maxlength="3" :label="__('recruitment.fields.currency')" :value="$currency" required />
                        </div>
                        <template x-for="(row, i) in rows" :key="i">
                            <div class="grid grid-cols-12 gap-2">
                                <input :name="`items[${i}][label]`" x-model="row.label" class="field col-span-6" aria-label="{{ __('lifecycle.settlement.label') }}" placeholder="{{ __('lifecycle.settlement.label') }}">
                                <select :name="`items[${i}][type]`" x-model="row.type" class="field col-span-3" aria-label="{{ __('lifecycle.settlement.type') }}">
                                    <option value="earning">+ {{ __('payroll.types.earning') }}</option><option value="deduction">− {{ __('payroll.types.deduction') }}</option>
                                </select>
                                <input :name="`items[${i}][amount]`" x-model="row.amount" inputmode="decimal" class="field col-span-2" aria-label="{{ __('lifecycle.settlement.amount') }}" placeholder="0.00">
                                <button type="button" class="col-span-1 text-danger" x-on:click="remove(i)" aria-label="{{ __('common.delete') }}">×</button>
                            </div>
                        </template>
                        <button type="button" class="btn-secondary" x-on:click="add()"><i data-lucide="plus" class="size-4"></i>{{ __('lifecycle.settlement.add_line') }}</button>
                        <p class="text-end font-semibold">{{ __('lifecycle.settlement.net') }}: <span class="tabular-nums" x-text="net"></span></p>
                        @foreach ($errors->getMessages() as $key => $messages)
                            @if (str_starts_with($key, 'items'))<p class="text-sm text-danger">{{ $messages[0] }}</p>@break @endif
                        @endforeach
                        <x-ui.textarea name="notes" :label="__('lifecycle.note')" :value="$settlement?->notes" rows="2" />
                        <button class="btn-primary">{{ __('lifecycle.settlement.save') }}</button>
                    </form>
                    @if ($settlement)
                        <form method="POST" action="{{ route('tenant.lifecycle.settlements.action', $settlement->id) }}" class="mt-3">@csrf
                            <button name="action" value="approve" class="btn-secondary">{{ __('lifecycle.settlement.approve') }} ({{ money($settlement->net_minor, $settlement->currency) }})</button>
                        </form>
                    @endif
                @else
                    <p class="mt-4 text-sm text-ink-subtle">—</p>
                @endcan
            @endif
        </section>

        {{-- Exit interview --}}
        <section class="card p-6 lg:col-span-2" aria-labelledby="ei-h">
            <h2 id="ei-h" class="font-semibold">{{ __('lifecycle.interview') }}</h2>
            @if ($interview)
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-ink-muted">{{ __('lifecycle.conducted_on') }}</dt><dd>{{ $interview->conducted_on->toDateString() }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('lifecycle.primary_reason') }}</dt><dd>{{ __('lifecycle.reasons.'.$interview->primary_reason) }}</dd></div>
                    @if ($interview->would_rejoin !== null)<div><dt class="text-ink-muted">{{ __('lifecycle.would_rejoin') }}</dt><dd>{{ $interview->would_rejoin ? __('common.yes') : __('common.no') }}</dd></div>@endif
                    @foreach ((array) $interview->ratings as $k => $v)
                        @if ($v)<div class="flex justify-between"><dt class="text-ink-muted">{{ __('lifecycle.rating_keys.'.$k) }}</dt><dd>{{ str_repeat('★', (int) $v) }}</dd></div>@endif
                    @endforeach
                    @if ($interview->feedback)<div><dt class="text-ink-muted">{{ __('lifecycle.feedback') }}</dt><dd class="whitespace-pre-line">{{ $interview->feedback }}</dd></div>@endif
                </dl>
            @else
                @can('offboarding.manage')
                    <form method="POST" action="{{ route('tenant.lifecycle.exit.interview', $employee) }}" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.input name="conducted_on" type="date" :label="__('lifecycle.conducted_on')" :value="now()->toDateString()" required />
                        <x-ui.select name="primary_reason" :label="__('lifecycle.primary_reason')" :options="__('lifecycle.reasons')" required />
                        <fieldset>
                            <legend class="label">{{ __('lifecycle.ratings') }}</legend>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach (__('lifecycle.rating_keys') as $k => $l)
                                    <label class="text-sm">{{ $l }}
                                        <select name="ratings[{{ $k }}]" class="field mt-1"><option value="">—</option>@for ($r = 5; $r >= 1; $r--)<option value="{{ $r }}">{{ $r }}</option>@endfor</select>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <x-ui.select name="would_rejoin" :label="__('lifecycle.would_rejoin')" :options="['1' => __('common.yes'), '0' => __('common.no')]" placeholder="—" />
                        <x-ui.textarea name="feedback" :label="__('lifecycle.feedback')" rows="4" />
                        <button class="btn-primary w-full">{{ __('lifecycle.interview') }}</button>
                    </form>
                @else
                    <p class="mt-3 text-sm text-ink-subtle">—</p>
                @endcan
            @endif
        </section>
    </div>
</x-layouts.tenant>
