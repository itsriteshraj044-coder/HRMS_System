<x-layouts.tenant :title="$case->number">
    <x-ui.page-header :title="$case->number.' — '.$case->title" :subtitle="$case->employee->display_name.' · '.__('disciplinary.types.'.$case->type).' · '.$case->incident_date->toFormattedDateString()">
        <x-slot:actions>
            <a href="{{ route('tenant.disciplinary.index') }}" class="btn-secondary">{{ __('disciplinary.title') }}</a>
            <span class="badge bg-surface-sunken text-ink-muted">{{ __('disciplinary.statuses.'.$case->status) }}</span>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <article class="card p-6">
                <p class="whitespace-pre-line text-sm">{{ $case->description }}</p>
                @if ($case->hearing_at)<p class="mt-4 text-sm"><span class="text-ink-muted">{{ __('disciplinary.fields.hearing_at') }}:</span> {{ $case->hearing_at->setTimezone($tz)->format('d M Y H:i') }}</p>@endif
                @if ($case->outcome)<div class="mt-4 rounded-lg bg-surface-sunken p-4 text-sm"><p class="font-medium">{{ __('disciplinary.fields.outcome') }}</p><p class="mt-1 whitespace-pre-line">{{ $case->outcome }}</p></div>@endif
                @unless ($isSubject)<p class="mt-4 text-xs text-ink-subtle">{{ $case->shared_with_employee ? __('disciplinary.shared') : __('disciplinary.not_shared') }}{{ $case->createdBy ? ' · '.$case->createdBy->name : '' }}</p>@endunless
            </article>

            @if ($case->employee_acknowledged_at)
                <section class="card p-6">
                    <p class="text-sm text-success">{{ __('disciplinary.acknowledged_on', ['date' => $case->employee_acknowledged_at->toFormattedDateString()]) }}</p>
                    @if ($case->employee_response)<p class="mt-2 text-sm font-medium">{{ __('disciplinary.employee_response') }}</p><p class="whitespace-pre-line text-sm">{{ $case->employee_response }}</p>@endif
                </section>
            @elseif ($isSubject)
                <form method="POST" action="{{ route('tenant.disciplinary.acknowledge', $case) }}" class="card space-y-3 p-6" novalidate>@csrf
                    <x-ui.textarea name="employee_response" :label="__('disciplinary.response')" rows="4" />
                    <button class="btn-primary">{{ __('disciplinary.acknowledge') }}</button>
                </form>
            @endif
        </div>

        @if ($canManage)
            <section class="card h-fit p-6">
                <form method="POST" action="{{ route('tenant.disciplinary.update', $case) }}" class="space-y-3" novalidate>@csrf @method('PUT')
                    <x-ui.select name="status" :label="__('disciplinary.fields.status')" :options="__('disciplinary.statuses')" :value="$case->status" />
                    <x-ui.input name="hearing_at" type="datetime-local" :label="__('disciplinary.fields.hearing_at')" :value="$case->hearing_at?->setTimezone($tz)->format('Y-m-d\TH:i')" />
                    <x-ui.textarea name="outcome" :label="__('disciplinary.fields.outcome')" :value="$case->outcome" rows="4" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="shared_with_employee" value="1" @checked($case->shared_with_employee) class="accent-[var(--brand-primary)]"> {{ __('disciplinary.share') }}</label>
                    <button class="btn-primary w-full">{{ __('common.save') }}</button>
                </form>
                <p class="mt-3 text-xs text-ink-subtle">{{ __('disciplinary.disclaimer') }}</p>
            </section>
        @endif
    </div>
</x-layouts.tenant>
