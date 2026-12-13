<x-layouts.public :tenant="$tenant" :title="$opening->title.' — '.$tenant->name">
    <a href="{{ route('tenant.careers.index') }}" class="text-sm text-brand hover:underline">← {{ __('careers.back') }}</a>
    <article class="card p-6">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $opening->title }}</h1>
        <p class="mt-1 text-sm text-ink-muted">
            {{ collect([$opening->department?->name, $opening->location ?: $opening->branch?->name, __('employees.types.'.$opening->employment_type)])->filter()->implode(' · ') }}
        </p>
        @if ($opening->show_salary && $opening->currency && ($opening->salary_min_minor || $opening->salary_max_minor))
            <p class="mt-2 text-sm"><span class="text-ink-muted">{{ __('careers.salary') }}:</span>
                {{ collect([$opening->salary_min_minor, $opening->salary_max_minor])->filter()->map(fn ($m) => money($m, $opening->currency))->implode(' – ') }}</p>
        @endif
        @if ($opening->closes_on)<p class="mt-1 text-xs text-ink-subtle">{{ __('careers.closes', ['date' => $opening->closes_on->toFormattedDateString()]) }}</p>@endif
        <div class="mt-5 whitespace-pre-line text-sm leading-relaxed">{{ $opening->description }}</div>
        @if ($opening->requirements)
            <div class="mt-5 whitespace-pre-line border-t border-line pt-5 text-sm leading-relaxed">{{ $opening->requirements }}</div>
        @endif
    </article>

    @if (session('status'))
        {{-- Flash already shown by the layout; hide the form after a successful application. --}}
    @elseif ($opening->isAcceptingApplications())
        <section class="card p-6" aria-labelledby="apply-h">
            <h2 id="apply-h" class="text-lg font-semibold">{{ __('careers.apply') }}</h2>
            <form method="POST" action="{{ route('tenant.careers.apply', $opening->slug) }}" enctype="multipart/form-data" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>@csrf
                <x-ui.input name="first_name" :label="__('recruitment.first_name')" autocomplete="given-name" required />
                <x-ui.input name="last_name" :label="__('recruitment.last_name')" autocomplete="family-name" />
                <x-ui.input name="email" type="email" :label="__('recruitment.email')" autocomplete="email" required />
                <x-ui.input name="phone" type="tel" :label="__('recruitment.phone')" autocomplete="tel" />
                <x-ui.input name="current_company" :label="__('careers.current_company')" autocomplete="organization" />
                <x-ui.input name="linkedin_url" type="url" :label="__('careers.linkedin')" />
                <div class="sm:col-span-2">
                    <x-ui.textarea name="cover_letter" :label="__('careers.cover_letter')" rows="5" />
                </div>
                <div class="sm:col-span-2">
                    <label for="f-resume" class="label">{{ __('recruitment.resume') }} <span class="text-danger">*</span></label>
                    <input id="f-resume" type="file" name="resume" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="field py-1.5" required>
                    @error('resume')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                {{-- Honeypot for bots; hidden from people and assistive tech. --}}
                <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <div class="sm:col-span-2">
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" class="mt-1 accent-[var(--brand-primary)]" required> {{ __('careers.consent', ['company' => $tenant->name]) }}</label>
                    @error('consent')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2"><button class="btn-primary">{{ __('careers.submit') }}</button></div>
            </form>
        </section>
    @else
        <p class="card p-6 text-sm text-ink-muted">{{ __('recruitment.errors.closed') }}</p>
    @endif
</x-layouts.public>
