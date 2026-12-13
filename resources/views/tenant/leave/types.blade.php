<x-layouts.tenant :title="__('leave.types.title')">
    <x-ui.page-header :title="__('leave.types.title')" :subtitle="__('leave.types.subtitle')">
        <x-slot:actions><a href="{{ route('tenant.leave.balances') }}" class="btn-secondary">{{ __('leave.balances.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    @php
        $t = fn ($k) => __('leave.types.'.$k);
        $fields = function ($type = null) use ($t) {
            return view('tenant.leave._type-fields', ['type' => $type, 't' => $t])->render();
        };
    @endphp

    <div class="space-y-3">
        @foreach ($types as $type)
            <details class="card p-5" @if ($errors->any() && old('_type') == $type->id) open @endif>
                <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-3">
                    <span class="flex items-center gap-2 font-medium"><span class="size-3 rounded-full" style="background: {{ $type->color }}"></span>{{ $type->name }}
                        <span class="text-xs font-normal text-ink-subtle">{{ $type->key }}</span>
                        @unless ($type->is_active)<span class="badge bg-surface-sunken text-ink-muted">{{ __('common.inactive') }}</span>@endunless</span>
                    <span class="text-sm text-ink-muted">{{ $type->annual_quota ?? __('leave.unlimited') }} · {{ $type->is_paid ? $t('paid') : $t('unpaid') }} · {{ __('leave.types.accruals.'.$type->accrual) }} · {{ $t('requests') }}: {{ $type->requests_count }}</span>
                </summary>
                <form method="POST" action="{{ route('tenant.leave.types.update', $type->id) }}" class="mt-4 border-t border-line pt-4" novalidate>@csrf @method('PUT')
                    <input type="hidden" name="_type" value="{{ $type->id }}">
                    {!! $fields($type) !!}
                    <button class="btn-primary mt-4">{{ __('common.save') }}</button>
                </form>
            </details>
        @endforeach
    </div>

    <section class="card p-6">
        <h2 class="font-semibold">{{ $t('new') }}</h2>
        <form method="POST" action="{{ route('tenant.leave.types.store') }}" class="mt-4" novalidate>@csrf
            {!! $fields(null) !!}
            <button class="btn-primary mt-4">{{ __('common.create') }}</button>
        </form>
    </section>
</x-layouts.tenant>
