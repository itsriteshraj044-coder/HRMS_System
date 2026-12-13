@php $latest = $history->first(); @endphp
<x-layouts.tenant :title="__('payroll.salary.employee_title', ['name' => $employee->display_name])">
    <x-ui.page-header :title="__('payroll.salary.employee_title', ['name' => $employee->display_name])" :subtitle="$employee->employee_code" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($latest)
                <section class="card p-6">
                    <dl class="grid gap-4 text-sm sm:grid-cols-3">
                        <div><dt class="text-ink-subtle">{{ __('payroll.salary.monthly_gross') }}</dt><dd class="text-xl font-semibold">{{ money($latest->monthlyTotal('earning'), $latest->currency) }}</dd></div>
                        <div><dt class="text-ink-subtle">{{ __('payroll.salary.monthly_net') }}</dt><dd class="text-xl font-semibold">{{ money($latest->monthlyTotal('earning') - $latest->monthlyTotal('deduction'), $latest->currency) }}</dd></div>
                        <div><dt class="text-ink-subtle">{{ __('payroll.salary.ctc') }}</dt><dd class="text-xl font-semibold">{{ money($latest->annual_ctc_minor, $latest->currency) }}</dd></div>
                    </dl>
                    <table class="mt-5 w-full text-sm">
                        <tbody class="divide-y divide-line">
                            @foreach ($latest->components as $c)
                                <tr><td class="py-2">{{ $c['name'] }} <span class="text-xs text-ink-subtle">{{ __('payroll.types.'.$c['type']) }}</span></td><td class="py-2 text-end tabular-nums">{{ money($c['monthly_minor'], $latest->currency) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @else
                <p class="card p-6 text-sm text-ink-subtle">{{ __('payroll.salary.none') }}</p>
            @endif

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('payroll.salary.history') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($history as $h)
                        <li class="flex justify-between gap-3 py-2"><span>{{ $h->effective_from->toDateString() }} @if ($h->remarks)<span class="text-xs text-ink-subtle">— {{ $h->remarks }}</span>@endif</span><span class="tabular-nums">{{ money($h->annual_ctc_minor, $h->currency) }}</span></li>
                    @empty
                        <li class="py-2 text-ink-subtle">—</li>
                    @endforelse
                </ul>
            </section>
        </div>

        @can('payroll.manage')
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('payroll.salary.revise') }}</h2>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('payroll.salary.revise_help') }}</p>
                @error('components')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
                <form method="POST" action="{{ route('tenant.payroll.salary.revise', $employee) }}" class="mt-4 space-y-3" novalidate>@csrf
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input name="currency" maxlength="3" :label="__('payroll.salary.currency')" :value="$latest?->currency ?? $currency" required />
                        <x-ui.input name="effective_from" type="date" :label="__('payroll.salary.effective_from')" :value="now()->toDateString()" required />
                    </div>
                    @php $prev = collect($latest?->components ?? [])->keyBy('component_id'); @endphp
                    @foreach ($components->where('calculation', 'fixed') as $c)
                        <x-ui.input :name="'amounts['.$c->id.']'" inputmode="decimal" :label="$c->name.' ('.__('payroll.types.'.$c->type).')'"
                            :value="isset($prev[$c->id]) ? money_input($prev[$c->id]['monthly_minor'], $latest->currency) : null" :required="$c->is_basic" />
                    @endforeach
                    @foreach ($components->where('calculation', '!=', 'fixed') as $c)
                        <p class="text-xs text-ink-subtle">{{ $c->name }}: {{ __('payroll.calculations.'.$c->calculation) }} {{ rtrim(rtrim(bcdiv((string) $c->percent_bp, '100', 2), '0'), '.') }}%</p>
                    @endforeach
                    <x-ui.input name="remarks" :label="__('payroll.salary.remarks')" />
                    <button class="btn-primary w-full">{{ __('common.save') }}</button>
                </form>
            </section>
        @endcan
    </div>
</x-layouts.tenant>
