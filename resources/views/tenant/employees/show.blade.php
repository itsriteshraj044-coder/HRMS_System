@php $f = fn ($k) => __('employees.fields.'.$k); @endphp
<x-layouts.tenant :title="$employee->display_name">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            @include('partials.employee-avatar', ['employee' => $employee, 'size' => 'size-16'])
            <div>
                @can('employees.view')<p class="text-sm text-ink-subtle"><a href="{{ route('tenant.employees.index') }}" class="hover:text-brand">{{ __('employees.title') }}</a> /</p>@endcan
                <h1 class="flex flex-wrap items-center gap-3 text-2xl font-semibold tracking-tight">{{ $employee->display_name }} @include('partials.employee-status', ['status' => $employee->status])</h1>
                <p class="text-sm text-ink-muted">{{ $employee->employee_code }} · {{ $employee->designation?->name ?? '—' }} · {{ $employee->department?->name ?? '—' }}</p>
            </div>
        </div>
        @php
            $modules = app(\App\Services\Modules\ModuleManager::class);
            $isSelf = $employee->user_id === auth()->id();
        @endphp
        <div class="flex flex-wrap gap-2">
            @if (! $isSelf && $modules->isUsable('documents') && auth()->user()->can('documents.manage'))
                <a href="{{ route('tenant.documents.employee', $employee) }}" class="btn-secondary"><i data-lucide="file-text" class="size-4"></i>{{ __('nav.documents') }}</a>
            @endif
            @if (! $isSelf && $modules->isUsable('offboarding') && auth()->user()->can('offboarding.view') && in_array($employee->status, ['notice', 'resigned', 'terminated', 'retired'], true))
                <a href="{{ route('tenant.lifecycle.exit', $employee) }}" class="btn-secondary"><i data-lucide="log-out" class="size-4"></i>{{ __('lifecycle.exit') }}</a>
            @endif
            @if ($canEdit)
                <a href="{{ route('tenant.employees.edit', $employee) }}" class="btn-secondary"><i data-lucide="pencil" class="size-4"></i>{{ __('common.edit') }}</a>
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('employees.sections.job') }}</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    @foreach ([
                        'employment_type' => __('employees.types.'.$employee->employment_type),
                        'category' => $employee->category,
                        'date_of_joining' => $employee->date_of_joining?->toDateString(),
                        'probation_end_date' => $employee->probation_end_date?->toDateString(),
                        'confirmation_date' => $employee->confirmation_date?->toDateString(),
                        'branch_id' => $employee->branch?->name,
                        'department_id' => $employee->department?->name,
                        'designation_id' => $employee->designation?->name,
                        'grade_id' => $employee->grade?->name,
                        'cost_centre_id' => $employee->costCentre?->name,
                        'legal_entity_id' => $employee->legalEntity?->name,
                        'business_unit_id' => $employee->businessUnit?->name,
                        'work_location' => $employee->work_location,
                        'notice_start_date' => $employee->notice_start_date?->toDateString(),
                        'exit_date' => $employee->exit_date?->toDateString(),
                        'exit_reason' => $employee->exit_reason,
                    ] as $k => $val)
                        @if ($val !== null && $val !== '')
                            <div><dt class="text-ink-subtle">{{ $f($k) }}</dt><dd class="font-medium">{{ $val }}</dd></div>
                        @endif
                    @endforeach
                    <div><dt class="text-ink-subtle">{{ $f('reporting_manager_id') }}</dt><dd class="font-medium">
                        @if ($employee->manager)<a href="{{ route('tenant.employees.show', $employee->manager) }}" class="text-brand hover:underline">{{ $employee->manager->display_name }}</a>@else — @endif
                    </dd></div>
                </dl>
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('employees.sections.contact') }}</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    @foreach (['work_email' => $employee->work_email, 'phone' => $employee->phone, 'personal_email' => $employee->personal_email,
                               'date_of_birth' => $employee->date_of_birth?->toDateString(), 'gender' => $employee->gender ? __('employees.genders.'.$employee->gender) : null,
                               'marital_status' => $employee->marital_status ? __('employees.marital.'.$employee->marital_status) : null,
                               'nationality' => $employee->nationality, 'blood_group' => $employee->blood_group] as $k => $val)
                        <div><dt class="text-ink-subtle">{{ $f($k) }}</dt><dd class="font-medium break-words">{{ $val ?: '—' }}</dd></div>
                    @endforeach
                    <div class="sm:col-span-3 grid gap-4 sm:grid-cols-2">
                        <div><dt class="text-ink-subtle">{{ $f('current_address') }}</dt><dd class="whitespace-pre-line">{{ $employee->current_address ?: '—' }}</dd></div>
                        <div><dt class="text-ink-subtle">{{ $f('permanent_address') }}</dt><dd class="whitespace-pre-line">{{ $employee->permanent_address ?: '—' }}</dd></div>
                    </div>
                </dl>
                @if ($employee->emergency_contacts)
                    <h3 class="mt-6 text-sm font-semibold">{{ __('employees.sections.emergency') }}</h3>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($employee->emergency_contacts as $c)
                            <li>{{ $c['name'] ?? '' }} @if (! empty($c['relation']))<span class="text-ink-subtle">({{ $c['relation'] }})</span>@endif · {{ $c['phone'] ?? '' }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @php $canBackground = $canEdit || ($employee->user_id === auth()->id() && auth()->user()->can('ess.update_profile')); $b = fn ($k) => __('employees.background.'.$k); @endphp
            <section class="card p-6" aria-labelledby="bg-h">
                <h2 id="bg-h" class="font-semibold">{{ $b('education') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($employee->educations as $ed)
                        <li class="flex items-start justify-between gap-3 py-2">
                            <span><span class="font-medium">{{ $ed->qualification }}</span>{{ $ed->field_of_study ? ' · '.$ed->field_of_study : '' }}
                                <span class="block text-xs text-ink-subtle">{{ $ed->institution }}{{ $ed->start_year || $ed->end_year ? ' · '.($ed->start_year ?? '…').'–'.($ed->end_year ?? $b('present')) : '' }}{{ $ed->grade ? ' · '.$ed->grade : '' }}</span></span>
                            @if ($canBackground)<form method="POST" action="{{ route('tenant.employees.educations.destroy', [$employee, $ed->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ $b('remove') }}</button></form>@endif
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ $b('none') }}</li>
                    @endforelse
                </ul>
                @if ($canBackground)
                    <details class="mt-3"><summary class="cursor-pointer text-sm font-medium text-brand">{{ $b('add_education') }}</summary>
                        <form method="POST" action="{{ route('tenant.employees.educations.store', $employee) }}" class="mt-3 grid gap-3 sm:grid-cols-3" novalidate>@csrf
                            <x-ui.input name="qualification" :label="$b('qualification')" required />
                            <x-ui.input name="institution" :label="$b('institution')" required />
                            <x-ui.input name="field_of_study" :label="$b('field_of_study')" />
                            <x-ui.input name="start_year" type="number" :label="$b('start_year')" />
                            <x-ui.input name="end_year" type="number" :label="$b('end_year')" />
                            <x-ui.input name="grade" :label="$b('grade')" />
                            <div class="sm:col-span-3"><button class="btn-secondary">{{ $b('add_education') }}</button></div>
                        </form>
                    </details>
                @endif

                <h2 class="mt-6 font-semibold">{{ $b('experience') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    @forelse ($employee->experiences as $ex)
                        <li class="flex items-start justify-between gap-3 py-2">
                            <span><span class="font-medium">{{ $ex->title }}</span> · {{ $ex->company }}
                                <span class="block text-xs text-ink-subtle">{{ $ex->start_date?->format('M Y') ?? '…' }} – {{ $ex->end_date?->format('M Y') ?? $b('present') }}</span>
                                @if ($ex->description)<span class="block text-xs text-ink-muted">{{ $ex->description }}</span>@endif</span>
                            @if ($canBackground)<form method="POST" action="{{ route('tenant.employees.experiences.destroy', [$employee, $ex->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ $b('remove') }}</button></form>@endif
                        </li>
                    @empty
                        <li class="py-2 text-ink-subtle">{{ $b('none') }}</li>
                    @endforelse
                </ul>
                @if ($canBackground)
                    <details class="mt-3"><summary class="cursor-pointer text-sm font-medium text-brand">{{ $b('add_experience') }}</summary>
                        <form method="POST" action="{{ route('tenant.employees.experiences.store', $employee) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                            <x-ui.input name="company" :label="$b('company')" required />
                            <x-ui.input name="title" :label="$b('title')" required />
                            <x-ui.input name="start_date" type="date" :label="$b('start_date')" />
                            <x-ui.input name="end_date" type="date" :label="$b('end_date')" />
                            <div class="sm:col-span-2"><x-ui.textarea name="description" :label="$b('description')" rows="2" /></div>
                            <div class="sm:col-span-2"><button class="btn-secondary">{{ $b('add_experience') }}</button></div>
                        </form>
                    </details>
                @endif
            </section>

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('employees.sections.sensitive') }}</h2>
                @if ($canSensitive)
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                        @foreach (\App\Models\Employee::SENSITIVE as $k)
                            <div><dt class="text-ink-subtle">{{ $f($k) }}</dt><dd class="font-mono">{{ in_array($k, ['bank_name'], true) ? ($employee->{$k} ?: '—') : \App\Models\Employee::mask($employee->{$k}) }}</dd></div>
                        @endforeach
                    </dl>
                @else
                    <p class="mt-3 text-sm text-ink-subtle">{{ __('employees.sensitive_hidden') }}</p>
                @endif
            </section>

            @if ($customFields->isNotEmpty())
                <section class="card p-6">
                    <h2 class="font-semibold">{{ __('custom_fields.section') }}</h2>
                    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                        @foreach ($customFields as $cf)
                            <div><dt class="text-ink-subtle">{{ $cf->label }}</dt><dd class="whitespace-pre-line">{{ \App\Services\Customisation\CustomFieldService::display($cf, $customValues[$cf->key] ?? null) }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif

            <section class="card p-6">
                <h2 class="font-semibold">{{ __('employees.sections.history') }}</h2>
                <ol class="mt-4 space-y-4 border-s border-line ps-5">
                    @forelse ($histories as $h)
                        <li class="relative">
                            <span class="absolute -start-[1.65rem] top-1 size-2.5 rounded-full bg-brand"></span>
                            <p class="text-sm font-medium">{{ __('employees.history.events.'.$h->event) }} <span class="text-xs font-normal text-ink-subtle">· {{ $h->effective_date->toDateString() }}</span></p>
                            @foreach (($h->new_values ?? []) as $field => $new)
                                @php
                                    $render = fn ($v) => $v === null ? '—' : (isset($lookups[$field]) ? ($lookups[$field][$v] ?? '#'.$v) : (in_array($field, ['status']) ? __('employees.statuses.'.$v) : (in_array($field, ['employment_type']) ? __('employees.types.'.$v) : $v)));
                                    $old = $h->old_values[$field] ?? null;
                                @endphp
                                @if ($h->event !== 'joined' || $new !== null)
                                    <p class="text-xs text-ink-muted">{{ $f($field) }}: @if ($h->event !== 'joined'){{ $render($old) }} → @endif{{ $render($new) }}</p>
                                @endif
                            @endforeach
                            @if ($h->remarks)<p class="text-xs italic text-ink-subtle">{{ $h->remarks }}</p>@endif
                        </li>
                    @empty
                        <li class="text-sm text-ink-subtle">{{ __('employees.history.empty') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>

        <div class="space-y-6">
            <section class="card p-6">
                <h2 class="font-semibold">{{ $f('account') }}</h2>
                @if ($employee->user)
                    <p class="mt-2 text-sm">{{ $employee->user->email }}</p>
                @else
                    <p class="mt-2 text-sm text-ink-subtle">{{ __('employees.no_account') }}</p>
                    @if ($canEdit && $employee->isCurrent())
                        @can('users.invite')
                            <form method="POST" action="{{ route('tenant.employees.invite', $employee) }}" class="mt-3 space-y-3" novalidate>@csrf
                                <x-ui.input name="password" type="password" id="employee-access-password" :label="__('users.temp_password')" :hint="__('users.temp_password_hint')" autocomplete="new-password" />
                                <x-ui.input name="password_confirmation" type="password" id="employee-access-password-confirm" :label="__('users.temp_password_confirm')" autocomplete="new-password" />
                                <button class="btn-secondary w-full" @disabled(! $employee->work_email)>{{ __('employees.invite') }}</button>
                                <p class="mt-1 text-xs text-ink-subtle">{{ __('employees.invite_help') }}</p>
                                @error('work_email')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                            </form>
                        @endcan
                    @endif
                @endif
            </section>

            @if ($employee->reports->isNotEmpty())
                <section class="card p-6">
                    <h2 class="font-semibold">{{ __('employees.sections.reports') }}</h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        @foreach ($employee->reports as $r)
                            <li><a href="{{ route('tenant.employees.show', $r) }}" class="text-brand hover:underline">{{ $r->display_name }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($canEdit)
                <section class="card p-6" x-data="{ action: '{{ $employee->status === 'probation' ? 'confirm' : ($employee->isCurrent() ? 'notice' : 'rehire') }}' }">
                    <h2 class="font-semibold">{{ __('employees.lifecycle') }}</h2>
                    <form method="POST" action="{{ route('tenant.employees.lifecycle', $employee) }}" class="mt-4 space-y-3" novalidate>
                        @csrf
                        <div class="space-y-1.5">
                            <label for="lc-action" class="label">{{ __('common.actions') }}</label>
                            <select id="lc-action" name="action" class="field" x-model="action">
                                @if ($employee->status === 'probation')<option value="confirm">{{ __('employees.lifecycle_actions.confirm') }}</option>@endif
                                @if (in_array($employee->status, ['probation', 'active'], true))<option value="notice">{{ __('employees.lifecycle_actions.notice') }}</option>@endif
                                @if ($employee->isCurrent())<option value="exit">{{ __('employees.lifecycle_actions.exit') }}</option>@endif
                                @unless ($employee->isCurrent())<option value="rehire">{{ __('employees.lifecycle_actions.rehire') }}</option>@endunless
                            </select>
                        </div>
                        <x-ui.input name="date" type="date" :label="__('employees.action_date')" :value="now()->toDateString()" required />
                        <div x-show="action === 'notice'"><x-ui.input name="exit_date" type="date" :label="$f('exit_date')" /></div>
                        <div x-show="action === 'exit'">
                            <x-ui.select name="exit_status" :label="__('employees.exit_status')" :options="collect(\App\Models\Employee::EXITED)->mapWithKeys(fn ($s) => [$s => __('employees.statuses.'.$s)])->all()" />
                        </div>
                        <div x-show="action === 'notice' || action === 'exit'"><x-ui.textarea name="reason" :label="__('employees.reason')" rows="2" /></div>
                        @error('action')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        <button class="btn-primary w-full">{{ __('common.submit') }}</button>
                    </form>
                </section>
            @endif

            @can('employees.delete')
                <section class="card border-danger/30 p-6">
                    <h2 class="font-semibold text-danger">{{ __('employees.delete') }}</h2>
                    <p class="mt-1 text-xs text-ink-subtle">{{ __('employees.delete_help') }}</p>
                    <form method="POST" action="{{ route('tenant.employees.destroy', $employee) }}" class="mt-3 space-y-3" novalidate>@csrf @method('DELETE')
                        <x-ui.input name="confirm" :label="$employee->employee_code" autocomplete="off" />
                        <button class="btn-danger w-full">{{ __('employees.delete') }}</button>
                    </form>
                </section>
            @endcan
        </div>
    </div>
</x-layouts.tenant>
