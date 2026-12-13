<x-layouts.tenant :title="$course->title">
    <x-ui.page-header :title="$course->title" :subtitle="collect([$course->category, $course->duration_minutes ? __('learning.minutes', ['count' => $course->duration_minutes]) : null, $course->is_mandatory ? __('learning.mandatory') : null])->filter()->implode(' · ')">
        <x-slot:actions>
            <a href="{{ route('tenant.learning.index') }}" class="btn-secondary">{{ __('learning.title') }}</a>
            @can('learning.manage')<a href="{{ route('tenant.learning.courses.manage', $course) }}" class="btn-secondary">{{ __('learning.assignments') }}</a>@endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <article class="card p-6 lg:col-span-2">
            @if ($course->description)<p class="text-ink-muted">{{ $course->description }}</p>@endif
            @if ($course->content_url)
                <a href="{{ $course->content_url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary mt-4"><i data-lucide="external-link" class="size-4"></i>{{ __('learning.open_material') }}</a>
            @endif
            @if ($course->content)
                <div class="mt-5 whitespace-pre-line border-t border-line pt-5 text-sm leading-relaxed">{{ $course->content }}</div>
            @endif
        </article>

        <div class="space-y-6">
            <section class="card p-6">
                @if ($assignment)
                    <h2 class="font-semibold">{{ __('learning.progress') }}</h2>
                    @include('tenant.learning.partials.assignment', ['a' => $assignment->setRelation('course', $course)])
                    @if ($assignment->status !== 'completed')
                        <form method="POST" action="{{ route('tenant.learning.progress', $course) }}" class="mt-4 space-y-3" novalidate x-data="{ p: {{ $assignment->progress }} }">@csrf
                            <label for="prog" class="label">{{ __('learning.update_progress') }}: <span x-text="p + '%'"></span></label>
                            <input id="prog" type="range" name="progress" min="0" max="100" step="10" x-model="p" class="w-full accent-[var(--brand-primary)]">
                            <div class="flex gap-2">
                                <button class="btn-secondary flex-1">{{ __('learning.update_progress') }}</button>
                                <button name="progress" value="100" class="btn-primary flex-1">{{ __('learning.mark_complete') }}</button>
                            </div>
                        </form>
                    @endif
                @elseif ($me && $course->self_enroll && $course->status === 'published')
                    <form method="POST" action="{{ route('tenant.learning.enroll', $course) }}">@csrf<button class="btn-primary w-full">{{ __('learning.enroll') }}</button></form>
                @else
                    <p class="text-sm text-ink-subtle">{{ __('learning.errors.no_self_enroll') }}</p>
                @endif
            </section>

            @if ($sessions->isNotEmpty())
                <section class="card p-6">
                    <h2 class="font-semibold">{{ __('learning.upcoming_sessions') }}</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($sessions as $s)
                            <li><a href="{{ route('tenant.training.show', $s) }}" class="text-brand hover:underline">{{ $s->title }}</a> · {{ $s->starts_at->setTimezone(app(\App\Support\Tenancy\TenantContext::class)->get()->timezone)->format('d M Y H:i') }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-layouts.tenant>
