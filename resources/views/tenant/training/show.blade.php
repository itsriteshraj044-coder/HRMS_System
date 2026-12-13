@php
    $active = $session->attendees->whereIn('status', ['registered', 'attended', 'absent']);
    $taken = $session->attendees->whereIn('status', ['registered', 'attended'])->count();
    $rated = $session->attendees->whereNotNull('rating');
    $upcoming = $session->status === 'scheduled' && $session->starts_at->isFuture();
@endphp
<x-layouts.tenant :title="$session->title">
    <x-ui.page-header :title="$session->title" :subtitle="$session->starts_at->setTimezone($tz)->format('D d M Y, H:i').'–'.$session->ends_at->setTimezone($tz)->format('H:i').' · '.__('learning.modes.'.$session->mode)">
        <x-slot:actions>
            <a href="{{ route('tenant.training.index') }}" class="btn-secondary">{{ __('learning.training') }}</a>
            @include('partials.claim-status', ['status' => $session->status, 'label' => __('learning.session_statuses.'.$session->status)])
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-ink-muted">{{ __('learning.session.trainer') }}</dt><dd>{{ $session->trainer ?: '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('learning.session.location') }}</dt><dd class="break-all">{{ $session->location ?: '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('learning.attendees') }}</dt><dd>{{ $session->capacity ? __('learning.seats', ['taken' => $taken, 'capacity' => $session->capacity]) : __('learning.seats_unlimited', ['taken' => $taken]) }}</dd></div>
                    @if ($session->course)<div class="sm:col-span-3"><dt class="text-ink-muted">{{ __('learning.session.course') }}</dt><dd><a href="{{ route('tenant.learning.show', $session->course) }}" class="text-brand hover:underline">{{ $session->course->title }}</a></dd></div>@endif
                </dl>
                @if ($session->description)<p class="mt-4 whitespace-pre-line border-t border-line pt-4 text-sm">{{ $session->description }}</p>@endif
                @if ($manage && $rated->isNotEmpty())<p class="mt-3 text-sm text-ink-muted">{{ __('learning.average_rating', ['rating' => number_format($rated->avg('rating'), 1)]) }} ({{ $rated->count() }})</p>@endif
            </section>

            @if ($manage)
                <section class="card p-6" aria-labelledby="att-h">
                    <h2 id="att-h" class="font-semibold">{{ __('learning.attendees') }}</h2>
                    <form method="POST" action="{{ route('tenant.training.attendance', $session) }}" class="mt-3">@csrf
                        <ul class="divide-y divide-line">
                            @forelse ($active as $att)
                                <li class="flex flex-wrap items-center justify-between gap-3 py-2">
                                    <span class="flex items-center gap-2 text-sm">@include('partials.employee-avatar', ['employee' => $att->employee, 'size' => 'size-7']) {{ $att->employee->display_name }}
                                        @if ($att->rating)<span class="text-xs text-ink-subtle">· {{ str_repeat('★', $att->rating) }}</span>@endif</span>
                                    <span class="flex gap-3 text-sm">
                                        @foreach (['attended', 'absent'] as $mark)
                                            <label class="flex items-center gap-1"><input type="radio" name="marks[{{ $att->employee_id }}]" value="{{ $mark }}" @checked($att->status === $mark) class="accent-[var(--brand-primary)]"> {{ __('learning.attendee_statuses.'.$mark) }}</label>
                                        @endforeach
                                    </span>
                                </li>
                            @empty
                                <li class="py-2 text-sm text-ink-subtle">—</li>
                            @endforelse
                        </ul>
                        @if ($active->isNotEmpty() && $session->status !== 'cancelled')<button class="btn-primary mt-3">{{ __('learning.attendance') }}</button>@endif
                    </form>
                </section>
            @endif
        </div>

        <div class="space-y-6">
            @if ($me)
                <section class="card p-6">
                    @if ($mine && $mine->status === 'registered')
                        <p class="font-medium text-brand">{{ __('learning.you_are_registered') }}</p>
                        @if ($upcoming)
                            <form method="POST" action="{{ route('tenant.training.cancel', $session) }}" class="mt-3">@csrf<button class="text-sm text-danger hover:underline">{{ __('learning.cancel_registration') }}</button></form>
                        @endif
                    @elseif ($mine && $mine->status === 'attended')
                        <p class="font-medium">{{ __('learning.attendee_statuses.attended') }}</p>
                        <form method="POST" action="{{ route('tenant.training.feedback', $session) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-ui.select name="rating" :label="__('learning.rating')" :options="[5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★']" :value="$mine->rating ?? 5" />
                            <x-ui.textarea name="feedback" :label="__('learning.feedback')" :value="$mine->feedback" rows="3" />
                            <button class="btn-secondary w-full">{{ __('learning.send_feedback') }}</button>
                        </form>
                    @elseif ($upcoming && $session->open_registration)
                        <form method="POST" action="{{ route('tenant.training.register', $session) }}">@csrf<button class="btn-primary w-full" @disabled($session->capacity && $taken >= $session->capacity)>{{ $session->capacity && $taken >= $session->capacity ? __('learning.errors.full') : __('learning.register') }}</button></form>
                    @elseif ($mine)
                        <p class="text-sm">{{ __('learning.attendee_statuses.'.$mine->status) }}</p>
                    @else
                        <p class="text-sm text-ink-subtle">{{ $upcoming ? __('learning.errors.invite_only') : __('learning.errors.session_closed') }}</p>
                    @endif
                </section>
            @endif

            @if ($manage)
                @if ($upcoming)
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('learning.enrol_employees') }}</h2>
                        <form method="POST" action="{{ route('tenant.training.enrol', $session) }}" class="mt-3 space-y-2" novalidate>@csrf
                            <label for="enr" class="sr-only">{{ __('learning.enrol_employees') }}</label>
                            <select id="enr" name="employee_ids[]" multiple size="6" class="field">@foreach ($employees as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                            <button class="btn-secondary w-full">{{ __('learning.enrol_employees') }}</button>
                        </form>
                    </section>
                @endif
                @if ($session->status === 'scheduled')
                    <form method="POST" action="{{ route('tenant.training.status', $session) }}" class="card flex flex-col gap-2 p-6">@csrf
                        @if ($session->starts_at->isPast())<button name="status" value="completed" class="btn-secondary">{{ __('learning.mark_completed') }}</button>@endif
                        <button name="status" value="cancelled" class="btn-secondary text-danger">{{ __('learning.cancel_session') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
</x-layouts.tenant>
