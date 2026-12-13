@php $r = fn ($k) => __('payroll.rule_packs.'.$k); @endphp
<x-layouts.tenant :title="$r('title')">
    <x-ui.page-header :title="$r('title')" />
    <p class="card border-warning/40 bg-warning/5 p-4 text-sm">{{ $r('disclaimer') }}</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($packs as $p)
                <a href="{{ route('tenant.payroll.rule-packs.edit', $p->id) }}" class="card flex flex-wrap items-center justify-between gap-3 p-4 transition hover:border-brand">
                    <span><span class="font-medium">{{ $p->name }}</span>
                        <span class="block text-xs text-ink-subtle">{{ $p->currency }}{{ $p->country_code ? ' · '.$p->country_code : '' }} · {{ $r('fields.effective_from') }} {{ $p->effective_from->toFormattedDateString() }}</span></span>
                    @include('partials.claim-status', ['status' => $p->status === 'active' ? 'approved' : ($p->status === 'retired' ? 'closed_grey' : 'pending'), 'label' => __('payroll.rule_packs.statuses.'.$p->status)])
                </a>
            @empty
                <p class="card p-8 text-center text-sm text-ink-subtle">{{ $r('none') }}</p>
            @endforelse
            <p class="text-xs text-ink-subtle">{{ $r('active_help') }}</p>

            <form method="POST" action="{{ route('tenant.payroll.gl-accounts') }}" class="card space-y-3 p-6" novalidate>@csrf @method('PUT')
                <h2 class="font-semibold">{{ __('payroll.journal.accounts') }}</h2>
                <p class="text-xs text-ink-subtle">{{ __('payroll.journal.accounts_help') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Services\Payroll\JournalExporter::ACCOUNT_KEYS as $k)
                        <x-ui.input :name="$k" :label="__('payroll.journal.keys.'.$k)" :value="$accounts[$k]" required />
                    @endforeach
                </div>
                <button class="btn-secondary">{{ __('common.save') }}</button>
            </form>
        </div>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ $r('new') }}</h2>
            <form method="POST" action="{{ route('tenant.payroll.rule-packs.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="$r('fields.name')" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input name="country_code" maxlength="2" :label="$r('fields.country_code')" />
                    <x-ui.input name="currency" maxlength="3" :label="$r('fields.currency')" :value="$currency" required />
                </div>
                <x-ui.input name="effective_from" type="date" :label="$r('fields.effective_from')" :value="today()->startOfMonth()->toDateString()" required />
                <x-ui.select name="template" :label="$r('template')" :options="__('payroll.rule_packs.templates')" value="blank" />
                <button class="btn-primary w-full">{{ $r('new') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
