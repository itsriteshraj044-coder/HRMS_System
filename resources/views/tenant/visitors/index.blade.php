<x-layouts.tenant :title="__('visitors.title')">
    <x-ui.page-header :title="__('visitors.title')" :subtitle="$day->isoFormat('dddd, D MMMM YYYY')">
        <x-slot:actions>
            <a href="?date={{ $day->copy()->subDay()->toDateString() }}" class="btn-secondary" aria-label="←">←</a>
            <a href="?" class="btn-secondary">{{ __('visitors.today') }}</a>
            <a href="?date={{ $day->copy()->addDay()->toDateString() }}" class="btn-secondary" aria-label="→">→</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-2 lg:col-span-2">
            @forelse ($visitors as $v)
                <article class="card flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-medium">{{ $v->name }}{{ $v->company ? ' · '.$v->company : '' }}</p>
                        <p class="text-xs text-ink-subtle">{{ $v->expected_at->setTimezone($tz)->format('H:i') }} · {{ $v->purpose }}{{ $v->host ? ' · '.__('visitors.host', ['name' => $v->host->display_name]) : '' }}{{ $v->branch ? ' · '.$v->branch->name : '' }}
                            @if ($v->checked_in_at) · {{ __('visitors.in_at', ['time' => $v->checked_in_at->setTimezone($tz)->format('H:i')]) }}@endif
                            @if ($v->checked_out_at) · {{ __('visitors.out_at', ['time' => $v->checked_out_at->setTimezone($tz)->format('H:i')]) }}@endif
                            @if ($v->badge_number) · #{{ $v->badge_number }}@endif</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="badge bg-surface-sunken text-ink-muted">{{ __('visitors.statuses.'.$v->status) }}</span>
                        @if ($desk && $v->status === 'expected')
                            <form method="POST" action="{{ route('tenant.visitors.check-in', $v->id) }}" class="flex gap-1">@csrf
                                <input name="badge_number" placeholder="{{ __('visitors.fields.badge_number') }}" class="field w-24 py-1 text-xs" aria-label="{{ __('visitors.fields.badge_number') }}">
                                <button class="btn-primary px-3 py-1.5 text-xs">{{ __('visitors.check_in') }}</button>
                            </form>
                        @elseif ($desk && $v->status === 'checked_in')
                            <form method="POST" action="{{ route('tenant.visitors.check-out', $v->id) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('visitors.check_out') }}</button></form>
                        @endif
                        @if ($v->status === 'expected' && ($desk || $v->created_by_user_id === auth()->id()))
                            <form method="POST" action="{{ route('tenant.visitors.cancel', $v->id) }}">@csrf<button class="text-xs text-danger hover:underline">{{ __('visitors.cancel') }}</button></form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('visitors.none') }}</p>
            @endforelse
        </div>

        @if ($desk || ($me && auth()->user()->can('visitors.invite')))
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ $desk ? __('visitors.new') : __('visitors.invite') }}</h2>
                <form method="POST" action="{{ route('tenant.visitors.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="name" :label="__('visitors.fields.name')" required />
                    <x-ui.input name="company" :label="__('visitors.fields.company')" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-ui.input name="email" type="email" :label="__('visitors.fields.email')" />
                        <x-ui.input name="phone" type="tel" :label="__('visitors.fields.phone')" />
                    </div>
                    <x-ui.input name="purpose" :label="__('visitors.fields.purpose')" required />
                    <x-ui.input name="expected_at" type="datetime-local" :label="__('visitors.fields.expected_at')" :value="now($tz)->format('Y-m-d\TH:i')" required />
                    @if ($desk)<x-ui.select name="host_employee_id" :label="__('visitors.fields.host')" :options="$hosts" placeholder="—" />@endif
                    @if ($branches)<x-ui.select name="branch_id" :label="__('visitors.fields.branch')" :options="$branches" placeholder="—" />@endif
                    @if ($desk)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="check_in_now" value="1" class="accent-[var(--brand-primary)]"> {{ __('visitors.check_in_now') }}</label>@endif
                    <button class="btn-primary w-full">{{ $desk ? __('visitors.new') : __('visitors.invite') }}</button>
                    <p class="text-xs text-ink-subtle">{{ __('visitors.privacy') }}</p>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
