<x-layouts.tenant :title="__('announcements.title')">
    <x-ui.page-header :title="__('announcements.title')">
        <x-slot:actions>
            @if ($manage)
                <a href="?" class="btn-secondary {{ ! $viewAll ? 'border-brand text-brand' : '' }}">{{ __('announcements.my_view') }}</a>
                <a href="?view=all" class="btn-secondary {{ $viewAll ? 'border-brand text-brand' : '' }}">{{ __('announcements.all_view') }}</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 {{ $manage ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-3 {{ $manage ? 'lg:col-span-2' : '' }}">
            @forelse ($items as $a)
                @php $read = $reads[$a->id] ?? null; @endphp
                <a href="{{ route('tenant.announcements.show', $a->id) }}" class="card block p-5 transition hover:border-brand {{ $a->is_pinned ? 'border-brand/40' : '' }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">{{ $a->title }}</h2>
                        <span class="flex gap-1">
                            @if ($a->is_pinned)<span class="badge bg-brand/10 text-brand">{{ __('announcements.pinned') }}</span>@endif
                            @if (! $read)<span class="badge bg-warning/10 text-warning">{{ __('announcements.new_badge') }}</span>@endif
                            @if ($a->publish_at->isFuture())<span class="badge bg-surface-sunken text-ink-muted">{{ __('announcements.scheduled') }}</span>@endif
                            @if ($a->expires_at?->isPast())<span class="badge bg-surface-sunken text-ink-muted">{{ __('announcements.expired') }}</span>@endif
                        </span>
                    </div>
                    <p class="mt-1 line-clamp-2 text-sm text-ink-muted">{{ $a->body }}</p>
                    <p class="mt-2 text-xs text-ink-subtle">{{ $a->publish_at->setTimezone($tz)->format('d M Y H:i') }} · {{ __('announcements.audiences.'.$a->audience) }}</p>
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('announcements.none') }}</p>
            @endforelse
            {{ $items->links() }}
        </div>

        @if ($manage)
            <section class="card h-fit p-6" x-data="{ audience: 'all' }">
                <h2 class="font-semibold">{{ __('announcements.new') }}</h2>
                <form method="POST" action="{{ route('tenant.announcements.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="title" :label="__('announcements.fields.title')" required />
                    <x-ui.textarea name="body" :label="__('announcements.fields.body')" rows="6" required />
                    <div>
                        <label for="aud" class="label">{{ __('announcements.fields.audience') }}</label>
                        <select id="aud" name="audience" x-model="audience" class="field">@foreach (__('announcements.audiences') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    </div>
                    <div x-show="audience === 'departments'" x-cloak>
                        <label for="ad" class="label">{{ __('announcements.fields.departments') }}</label>
                        <select id="ad" name="department_ids[]" multiple size="4" class="field">@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    </div>
                    <div x-show="audience === 'branches'" x-cloak>
                        <label for="ab" class="label">{{ __('announcements.fields.branches') }}</label>
                        <select id="ab" name="branch_ids[]" multiple size="4" class="field">@foreach ($branches as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    </div>
                    @foreach (['department_ids', 'branch_ids'] as $k)@error($k)<p class="text-sm text-danger">{{ $message }}</p>@enderror @endforeach
                    <x-ui.input name="publish_at" type="datetime-local" :label="__('announcements.fields.publish_at')" />
                    <x-ui.input name="expires_at" type="datetime-local" :label="__('announcements.fields.expires_at')" />
                    @foreach (['is_pinned', 'requires_acknowledgement', 'notify'] as $f)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $f }}" value="1" class="accent-[var(--brand-primary)]"> {{ __('announcements.fields.'.$f) }}</label>
                    @endforeach
                    <button class="btn-primary w-full">{{ __('announcements.new') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
