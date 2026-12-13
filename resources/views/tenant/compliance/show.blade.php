<x-layouts.tenant :title="$item->title">
    <x-ui.page-header :title="$item->title" :subtitle="__('compliance.categories.'.$item->category).' · '.__('compliance.frequencies.'.$item->frequency).' · '.__('compliance.states.'.$item->state())">
        <x-slot:actions><a href="{{ route('tenant.compliance.index') }}" class="btn-secondary">{{ __('compliance.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <p class="text-sm"><span class="text-ink-muted">{{ __('compliance.fields.due_on') }}:</span> <span class="font-medium {{ $item->state() === 'overdue' ? 'text-danger' : '' }}">{{ $item->due_on->toFormattedDateString() }}</span>
                    @if ($item->owner) · {{ __('compliance.owner_label', ['name' => $item->owner->name]) }}@endif</p>
                @if ($item->description)<p class="mt-3 whitespace-pre-line text-sm text-ink-muted">{{ $item->description }}</p>@endif
            </section>
            <section class="card p-6" aria-labelledby="hist-h">
                <h2 id="hist-h" class="font-semibold">{{ __('compliance.history') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($item->logs as $l)
                        <li class="py-2">{{ __('compliance.due', ['date' => $l->period_due_on->toFormattedDateString()]) }} → {{ __('compliance.fields.completed_on') }} {{ $l->completed_on->toFormattedDateString() }}
                            <span class="text-ink-subtle">{{ $l->user ? '· '.$l->user->name : '' }}</span>
                            @if ($l->evidence_path)· <a href="{{ route('tenant.compliance.evidence', $l->id) }}" class="text-brand hover:underline" target="_blank" rel="noopener">{{ __('compliance.evidence') }}</a>@endif
                            @if ($l->note)<p class="text-xs text-ink-muted">{{ $l->note }}</p>@endif</li>
                    @empty
                        <li class="py-2 text-ink-subtle">—</li>
                    @endforelse
                </ul>
            </section>
        </div>

        @if ($manage)
            <div class="space-y-6">
                @if ($item->is_active)
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('compliance.complete') }}</h2>
                        <form method="POST" action="{{ route('tenant.compliance.complete', $item->id) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>@csrf
                            <x-ui.input name="completed_on" type="date" :label="__('compliance.fields.completed_on')" :value="today()->toDateString()" required />
                            <x-ui.textarea name="note" :label="__('compliance.fields.note')" rows="2" />
                            <div><label for="ev" class="label">{{ __('compliance.fields.evidence') }}</label><input id="ev" type="file" name="evidence" class="field py-1.5">
                                @error('evidence')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror</div>
                            <button class="btn-primary w-full">{{ __('compliance.complete') }}</button>
                        </form>
                    </section>
                @endif
                <section class="card p-6">
                    <form method="POST" action="{{ route('tenant.compliance.update', $item->id) }}" class="space-y-3" novalidate>@csrf @method('PUT')
                        @include('tenant.compliance.partials.fields', ['item' => $item])
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($item->is_active) class="accent-[var(--brand-primary)]"> {{ __('compliance.fields.active') }}</label>
                        <button class="btn-secondary w-full">{{ __('common.save') }}</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
</x-layouts.tenant>
