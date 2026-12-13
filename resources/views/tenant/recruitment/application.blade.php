@php
    $c = $app->candidate;
    $final = in_array($app->stage, ['hired', 'rejected', 'withdrawn'], true);
    $tz = app(\App\Support\Tenancy\TenantContext::class)->get()->timezone;
    $accepted = $app->offers->firstWhere('status', 'accepted');
@endphp
<x-layouts.tenant :title="$c->fullName()">
    <x-ui.page-header :title="$c->fullName()" :subtitle="$app->opening->title.' · '.__('recruitment.stages.'.$app->stage)">
        <x-slot:actions>
            <a href="{{ route('tenant.recruitment.openings.show', $app->opening) }}" class="btn-secondary">{{ __('recruitment.pipeline') }}</a>
            @if ($c->resume_path)<a href="{{ route('tenant.recruitment.resume', $c) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('recruitment.download_resume') }}</a>@endif
            @can('recruitment.manage')
                @if (! $app->employee_id && ! $c->anonymized_at)
                    <form method="POST" action="{{ route('tenant.recruitment.candidates.erase', $c) }}" title="{{ __('prejoin.erase_help') }}">@csrf<button class="btn-secondary text-danger">{{ __('prejoin.erase') }}</button></form>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-ink-muted">{{ __('recruitment.email') }}</dt><dd><a href="mailto:{{ $c->email }}" class="text-brand hover:underline">{{ $c->email }}</a></dd></div>
                    <div><dt class="text-ink-muted">{{ __('recruitment.phone') }}</dt><dd>{{ $c->phone ?: '—' }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('recruitment.source') }}</dt><dd>{{ __('recruitment.sources.'.$c->source) }}</dd></div>
                    <div><dt class="text-ink-muted">{{ __('careers.current_company') }}</dt><dd>{{ $c->current_company ?: '—' }}</dd></div>
                    @if ($c->linkedin_url)
                        <div class="sm:col-span-2"><dt class="text-ink-muted">LinkedIn</dt><dd><a href="{{ $c->linkedin_url }}" class="text-brand hover:underline" target="_blank" rel="noopener noreferrer nofollow">{{ $c->linkedin_url }}</a></dd></div>
                    @endif
                    @if ($app->rating)<div><dt class="text-ink-muted">{{ __('recruitment.rating') }}</dt><dd>{{ str_repeat('★', $app->rating) }}{{ str_repeat('☆', 5 - $app->rating) }}</dd></div>@endif
                    @if ($app->rejection_reason)<div class="sm:col-span-2"><dt class="text-ink-muted">{{ __('recruitment.reason') }}</dt><dd>{{ $app->rejection_reason }}</dd></div>@endif
                </dl>
                @if ($app->cover_letter)
                    <div class="mt-4 whitespace-pre-line border-t border-line pt-4 text-sm">{{ $app->cover_letter }}</div>
                @endif
            </section>

            {{-- Interviews --}}
            <section class="card p-6" aria-labelledby="int-h">
                <h2 id="int-h" class="font-semibold">{{ __('recruitment.interviews') }}</h2>
                <ul class="mt-3 space-y-4">
                    @forelse ($app->interviews->sortBy('scheduled_at') as $i)
                        <li class="rounded-lg border border-line p-4 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-medium">{{ $i->title }} · {{ $i->scheduled_at->setTimezone($tz)->format('d M Y, H:i') }} · {{ $i->duration_minutes }}m · {{ __('recruitment.modes.'.$i->mode) }}</p>
                                @include('partials.claim-status', ['status' => $i->status, 'label' => __('recruitment.interview_statuses.'.$i->status)])
                            </div>
                            @if ($i->location)<p class="mt-1 break-all text-ink-muted">{{ $i->location }}</p>@endif
                            @if ($i->interviewer_ids)<p class="mt-1 text-ink-muted">{{ __('recruitment.interviewers') }}: {{ collect($i->interviewer_ids)->map(fn ($id) => $employeesById[$id] ?? null)->filter()->implode(', ') }}</p>@endif
                            @if ($i->feedback)
                                <p class="mt-2"><span class="font-medium">{{ __('recruitment.recommendations.'.$i->recommendation) }}</span> · {{ str_repeat('★', (int) $i->rating) }}</p>
                                <p class="mt-1 whitespace-pre-line text-ink-muted">{{ $i->feedback }}</p>
                            @elseif ($i->status === 'scheduled')
                                <form method="POST" action="{{ route('tenant.recruitment.interviews.feedback', $i->id) }}" class="mt-3 grid gap-2 sm:grid-cols-2" novalidate>@csrf
                                    <select name="rating" class="field" aria-label="{{ __('recruitment.rating') }}">@for ($r = 5; $r >= 1; $r--)<option value="{{ $r }}">{{ $r }} ★</option>@endfor</select>
                                    <select name="recommendation" class="field" aria-label="{{ __('recruitment.recommendation') }}">@foreach (__('recruitment.recommendations') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                                    <textarea name="feedback" rows="3" class="field sm:col-span-2" placeholder="{{ __('recruitment.feedback') }}" aria-label="{{ __('recruitment.feedback') }}"></textarea>
                                    <button class="btn-secondary sm:col-span-2">{{ __('recruitment.feedback') }}</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-ink-subtle">—</li>
                    @endforelse
                </ul>
                @can('recruitment.manage')
                    @unless ($final)
                        <details class="mt-4">
                            <summary class="cursor-pointer text-sm font-medium text-brand">{{ __('recruitment.schedule') }}</summary>
                            <form method="POST" action="{{ route('tenant.recruitment.applications.interview', $app) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                                <x-ui.input name="title" :label="__('recruitment.interview_title')" required />
                                <x-ui.input name="scheduled_at" type="datetime-local" :label="__('recruitment.when')" required />
                                <x-ui.input name="duration_minutes" type="number" min="15" max="480" value="60" :label="__('recruitment.duration')" required />
                                <x-ui.select name="mode" :label="__('recruitment.mode')" :options="__('recruitment.modes')" value="video" />
                                <div class="sm:col-span-2"><x-ui.input name="location" :label="__('recruitment.location')" /></div>
                                <div class="sm:col-span-2">
                                    <label for="f-int" class="label">{{ __('recruitment.interviewers') }}</label>
                                    <select id="f-int" name="interviewer_ids[]" multiple size="5" class="field">@foreach ($interviewers as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                                </div>
                                <button class="btn-primary sm:col-span-2">{{ __('recruitment.schedule') }}</button>
                            </form>
                        </details>
                    @endunless
                @endcan
            </section>

            @php $accepted = $app->offers->firstWhere('status', 'accepted'); @endphp
            @if ($accepted && ! $app->employee_id)
                <section class="card p-6" aria-labelledby="pj-h">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="pj-h" class="font-semibold">{{ __('prejoin.hr_title') }}</h2>
                        @can('recruitment.manage')<form method="POST" action="{{ route('tenant.recruitment.prejoin.resend', $accepted) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('prejoin.resend') }}</button></form>@endcan
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">{{ $accepted->prejoin_submitted_at ? __('prejoin.status_submitted', ['date' => $accepted->prejoin_submitted_at->toFormattedDateString()]) : __('prejoin.status_pending') }}</p>
                    @if ($accepted->prejoin_data)
                        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                            @foreach ((array) $accepted->prejoin_data as $k => $val)
                                @if ($val)<div><dt class="text-ink-muted">{{ __('prejoin.fields.'.$k) }}</dt><dd class="whitespace-pre-line">{{ $k === 'gender' ? __('employees.genders.'.$val) : $val }}</dd></div>@endif
                            @endforeach
                        </dl>
                    @endif
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @forelse ($accepted->prejoinDocuments as $doc)
                            <li class="flex justify-between py-1.5"><span>{{ $doc->label }}</span><a href="{{ route('tenant.recruitment.prejoin.document', $doc->id) }}" class="text-brand hover:underline" target="_blank" rel="noopener">{{ __('common.view') }}</a></li>
                        @empty
                            <li class="py-1.5 text-ink-subtle">{{ __('prejoin.no_documents') }}</li>
                        @endforelse
                    </ul>
                </section>
            @endif

            {{-- Offers --}}
            <section class="card p-6" aria-labelledby="off-h">
                <h2 id="off-h" class="font-semibold">{{ __('recruitment.offers') }}</h2>
                <ul class="mt-3 space-y-3">
                    @forelse ($app->offers->sortByDesc('id') as $o)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-4 text-sm">
                            <div>
                                <p class="font-medium">{{ money($o->annual_salary_minor, $o->currency) }} · {{ $o->designation?->name ?? $app->opening->title }}</p>
                                <p class="text-ink-muted">{{ __('recruitment.joining_date') }} {{ $o->joining_date->toDateString() }} · {{ __('recruitment.expires_on') }} {{ $o->expires_on->toDateString() }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                @include('partials.claim-status', ['status' => $o->status, 'label' => __('recruitment.offer_statuses.'.$o->status)])
                                @can('recruitment.manage')
                                    @if (in_array($o->status, ['draft', 'sent'], true))
                                        <form method="POST" action="{{ route('tenant.recruitment.offers.action', $o) }}" class="flex gap-2">@csrf
                                            <button name="action" value="send" class="btn-secondary px-3 py-1.5 text-xs">{{ __('recruitment.send_offer') }}</button>
                                            <button name="action" value="withdraw" class="btn-secondary px-3 py-1.5 text-xs text-danger">{{ __('recruitment.withdraw_offer') }}</button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-ink-subtle">—</li>
                    @endforelse
                </ul>
                @can('recruitment.manage')
                    @if ($accepted && ! $app->employee_id)
                        @can('employees.create')
                            <form method="POST" action="{{ route('tenant.recruitment.applications.hire', $app) }}" class="mt-4 rounded-lg border border-success/40 bg-success/5 p-4">@csrf
                                <p class="text-sm">{{ __('recruitment.hire_help') }}</p>
                                <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="onboarding" value="0"><input type="checkbox" name="onboarding" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('lifecycle.types.onboarding') }}</label>
                                <button class="btn-primary mt-3">{{ __('recruitment.hire') }}</button>
                            </form>
                        @endcan
                    @elseif ($app->employee_id)
                        <p class="mt-4 text-sm"><a href="{{ route('tenant.employees.show', $app->employee) }}" class="text-brand hover:underline">{{ __('recruitment.stages.hired') }} →</a></p>
                    @elseif (! $final)
                        <details class="mt-4">
                            <summary class="cursor-pointer text-sm font-medium text-brand">{{ __('recruitment.create_offer') }}</summary>
                            <form method="POST" action="{{ route('tenant.recruitment.applications.offer', $app) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                                <x-ui.select name="designation_id" :label="__('recruitment.fields.designation')" :options="$designations" :value="$app->opening->designation_id" placeholder="—" />
                                <x-ui.input name="currency" maxlength="3" :label="__('recruitment.fields.currency')" :value="$app->opening->currency ?? $currency" required />
                                <x-ui.input name="annual_salary" inputmode="decimal" :label="__('recruitment.annual_salary')" required />
                                <x-ui.input name="joining_date" type="date" :label="__('recruitment.joining_date')" required />
                                <x-ui.input name="expires_on" type="date" :label="__('recruitment.expires_on')" :value="now()->addDays(7)->toDateString()" required />
                                <div class="sm:col-span-2"><x-ui.textarea name="terms" :label="__('recruitment.terms')" rows="4" /></div>
                                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="send" value="1" class="accent-[var(--brand-primary)]"> {{ __('recruitment.send_now') }}</label>
                                <button class="btn-primary sm:col-span-2">{{ __('recruitment.create_offer') }}</button>
                            </form>
                        </details>
                    @endif
                @endcan
            </section>
        </div>

        <div class="space-y-6">
            @can('recruitment.manage')
                @unless ($final)
                    <section class="card p-6">
                        <h2 class="font-semibold">{{ __('recruitment.move_to') }}</h2>
                        <form method="POST" action="{{ route('tenant.recruitment.applications.stage', $app) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-ui.select name="stage" :label="__('recruitment.move_to')" :options="collect(__('recruitment.stages'))->except(['hired', $app->stage])->all()" />
                            <x-ui.input name="reason" :label="__('recruitment.reason')" />
                            <button class="btn-primary w-full">{{ __('recruitment.move') }}</button>
                        </form>
                    </section>
                @endunless
            @endcan

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('recruitment.add_note') }}</h2>
                <form method="POST" action="{{ route('tenant.recruitment.applications.note', $app) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-ui.textarea name="note" :label="__('recruitment.note')" rows="3" required />
                    <x-ui.select name="rating" :label="__('recruitment.rating')" :options="[5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★']" placeholder="—" />
                    <button class="btn-secondary w-full">{{ __('recruitment.add_note') }}</button>
                </form>
            </section>

            <section class="card p-6" aria-labelledby="tl-h">
                <h2 id="tl-h" class="font-semibold">{{ __('recruitment.timeline') }}</h2>
                <ol class="mt-3 space-y-3 border-s border-line ps-4 text-sm">
                    @foreach ($app->events->sortByDesc('id') as $e)
                        @php $d = $e->data ?? []; @endphp
                        <li>
                            <p class="font-medium">{{ __('recruitment.events.'.$e->type) }}
                                @if ($e->type === 'stage') — {{ __('recruitment.stages.'.($d['from'] ?? '')) }} → {{ __('recruitment.stages.'.($d['to'] ?? '')) }}@endif
                                @if ($e->type === 'offer' && isset($d['status'])) — {{ __('recruitment.offer_statuses.'.$d['status']) }}@endif
                                @if (in_array($e->type, ['interview', 'feedback'], true)) — {{ $d['title'] ?? $d['interview'] ?? '' }}@endif
                            </p>
                            @if (! empty($d['note']))<p class="whitespace-pre-line text-ink-muted">{{ $d['note'] }}</p>@endif
                            @if (! empty($d['reason']))<p class="text-ink-muted">{{ $d['reason'] }}</p>@endif
                            <p class="text-xs text-ink-subtle">{{ $e->created_at?->setTimezone($tz)->format('d M Y, H:i') }}{{ $e->user ? ' · '.$e->user->name : '' }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</x-layouts.tenant>
