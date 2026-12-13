<x-layouts.tenant :title="__('learning.training')">
    <x-ui.page-header :title="__('learning.training')" />
    <nav class="flex gap-2">
        <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ ! $past ? 'border-brand text-brand' : '' }}">{{ __('learning.upcoming') }}</a>
        <a href="?when=past" class="btn-secondary px-3 py-1.5 text-xs {{ $past ? 'border-brand text-brand' : '' }}">{{ __('learning.past') }}</a>
    </nav>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($sessions as $s)
                @php $myStatus = $mine[$s->id] ?? null; @endphp
                <a href="{{ route('tenant.training.show', $s) }}" class="card block p-5 transition hover:border-brand">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $s->title }}</p>
                        <span class="flex gap-2">
                            @if ($myStatus && $myStatus !== 'cancelled')<span class="badge bg-brand/10 text-brand">{{ __('learning.attendee_statuses.'.$myStatus) }}</span>@endif
                            @include('partials.claim-status', ['status' => $s->status, 'label' => __('learning.session_statuses.'.$s->status)])
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">{{ $s->starts_at->setTimezone($tz)->format('D d M Y, H:i') }}–{{ $s->ends_at->setTimezone($tz)->format('H:i') }} · {{ __('learning.modes.'.$s->mode) }}{{ $s->trainer ? ' · '.$s->trainer : '' }}</p>
                    <p class="text-xs text-ink-subtle">{{ $s->capacity ? __('learning.seats', ['taken' => $s->taken, 'capacity' => $s->capacity]) : __('learning.seats_unlimited', ['taken' => $s->taken]) }}{{ $s->course ? ' · '.$s->course->title : '' }}</p>
                </a>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('learning.no_sessions') }}</p>
            @endforelse
            {{ $sessions->links() }}
        </div>

        @can('training.manage')
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('learning.new_session') }}</h2>
                <form method="POST" action="{{ route('tenant.training.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    <x-ui.input name="title" :label="__('learning.session.title')" required />
                    @if ($courses)<x-ui.select name="course_id" :label="__('learning.session.course')" :options="$courses" placeholder="—" />@endif
                    <x-ui.input name="trainer" :label="__('learning.session.trainer')" />
                    <x-ui.select name="mode" :label="__('learning.session.mode')" :options="__('learning.modes')" value="onsite" />
                    <x-ui.input name="location" :label="__('learning.session.location')" />
                    <x-ui.input name="starts_at" type="datetime-local" :label="__('learning.session.starts_at')" required />
                    <x-ui.input name="ends_at" type="datetime-local" :label="__('learning.session.ends_at')" required />
                    <x-ui.input name="capacity" type="number" min="1" :label="__('learning.session.capacity')" />
                    <x-ui.textarea name="description" :label="__('learning.session.description')" rows="3" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="open_registration" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('learning.session.open_registration') }}</label>
                    <button class="btn-primary w-full">{{ __('learning.new_session') }}</button>
                </form>
            </section>
        @endcan
    </div>
</x-layouts.tenant>
