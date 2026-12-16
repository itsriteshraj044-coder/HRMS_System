<x-layouts.platform :title="__('onboarding.title')">
    @php
        $total = count($steps);
        $completed = (int) ($draft['completed'] ?? 0);
        $v = fn (string $key, $default = null) => old($key, data_get($draft, $key, $default));
    @endphp

    <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm text-ink-subtle">{{ __('onboarding.step_of', ['step' => $step, 'total' => $total]) }}</p>
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('onboarding.steps.'.$name) }}</h1>
        </div>
        <form method="POST" action="{{ route('platform.onboarding.cancel') }}">@csrf
            <button class="text-sm text-ink-muted hover:text-danger">{{ __('onboarding.cancel') }}</button>
        </form>
    </div>

    {{-- Progress rail --}}
    <ol class="grid grid-cols-5 gap-1.5 sm:grid-cols-10" aria-label="{{ __('onboarding.title') }}">
        @foreach ($steps as $n => $key)
            @php $reachable = $n <= $completed + 1; @endphp
            <li>
                @if ($reachable)
                    <a href="{{ route('platform.onboarding.show', $n) }}" @if ($n === $step) aria-current="step" @endif class="group block">
                @endif
                    <span class="block h-1.5 rounded-full {{ $n === $step ? 'bg-brand' : ($n <= $completed ? 'bg-brand/50' : 'bg-surface-sunken') }}"></span>
                    <span class="mt-1.5 hidden truncate text-xs sm:block {{ $n === $step ? 'font-medium text-brand' : 'text-ink-subtle' }}">{{ __('onboarding.steps.'.$key) }}</span>
                @if ($reachable)</a>@endif
            </li>
        @endforeach
    </ol>

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">
            <ul class="list-disc ps-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('platform.onboarding.store', $step) }}" class="card space-y-6 p-6" novalidate>
        @csrf
        <p class="text-sm text-ink-muted">{{ __('onboarding.'.$name.'.intro') }}</p>

        @switch($name)
            @case('company')
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="name" :label="__('onboarding.company.name')" :value="$v('name')" required autofocus />
                    <x-ui.input name="slug" :label="__('onboarding.company.slug')" :value="$v('slug')" required
                                :hint="__('onboarding.company.slug_help', ['example' => url(config('hrms.tenant_path_prefix').'/acme')])" />
                    <x-ui.input name="legal_name" :label="__('onboarding.company.legal_name')" :value="$v('legal_name')" />
                    <x-ui.input name="email" type="email" :label="__('onboarding.company.email')" :value="$v('email')" />
                    <x-ui.input name="phone" :label="__('onboarding.company.phone')" :value="$v('phone')" />
                    <x-ui.input name="website" type="url" :label="__('onboarding.company.website')" :value="$v('website')" placeholder="https://" />
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="address" class="block text-sm font-medium">{{ __('onboarding.company.address') }}</label>
                        <textarea id="address" name="address" rows="2" class="field">{{ $v('address') }}</textarea>
                    </div>
                </div>
                @break

            @case('industry')
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($industries as $i)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line p-3 hover:bg-surface-sunken has-[:checked]:border-brand has-[:checked]:bg-brand/5">
                            <input type="radio" name="industry_key" value="{{ $i->key }}" class="mt-1 accent-[var(--brand-primary)]" @checked($v('industry_key') === $i->key) required>
                            <span>
                                <span class="block text-sm font-medium">{{ $i->name }}</span>
                                <span class="block text-xs text-ink-subtle">{{ $i->description }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @break

            @case('branding')
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="branding[product_name]" :label="__('branding.fields.product_name')" :value="$v('branding.product_name', ($draft['name'] ?? '').' HR')" />
                    <x-ui.input name="branding[login_heading]" :label="__('branding.fields.login_heading')" :value="$v('branding.login_heading')" />
                    @foreach (['primary_color' => '#4F46E5', 'secondary_color' => '#0EA5E9', 'accent_color' => '#F59E0B', 'sidebar_color' => '#0F172A'] as $c => $default)
                        <div class="space-y-1.5" x-data="{ c: @js($v('branding.'.$c, $default)) }">
                            <label for="b-{{ $c }}" class="block text-sm font-medium">{{ __('branding.fields.'.$c) }}</label>
                            <div class="flex items-center gap-2">
                                <input type="color" x-model="c" class="h-10 w-12 cursor-pointer rounded-lg border border-line p-1" aria-label="{{ __('branding.fields.'.$c) }}">
                                <input id="b-{{ $c }}" name="branding[{{ $c }}]" x-model="c" class="field font-mono uppercase" maxlength="7">
                            </div>
                        </div>
                    @endforeach
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="b-welcome" class="block text-sm font-medium">{{ __('branding.fields.welcome_message') }}</label>
                        <textarea id="b-welcome" name="branding[welcome_message]" rows="2" maxlength="500" class="field">{{ $v('branding.welcome_message') }}</textarea>
                    </div>
                    <x-ui.input name="branding[support_email]" type="email" :label="__('branding.fields.support_email')" :value="$v('branding.support_email')" />
                    <x-ui.input name="branding[support_phone]" :label="__('branding.fields.support_phone')" :value="$v('branding.support_phone')" />
                    <label class="flex items-center gap-2 text-sm sm:col-span-2">
                        <input type="hidden" name="branding[show_powered_by]" value="0">
                        <input type="checkbox" name="branding[show_powered_by]" value="1" class="size-4 accent-[var(--brand-primary)]" @checked($v('branding.show_powered_by', true))>
                        {{ __('branding.fields.show_powered_by') }}
                    </label>
                </div>
                @break

            @case('admin')
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="owner_name" :label="__('onboarding.admin.name')" :value="$v('owner_name')" required autofocus />
                    <x-ui.input name="owner_email" type="email" :label="__('onboarding.admin.email')" :value="$v('owner_email')" required />
                    <x-ui.input name="owner_password" type="password" :label="__('onboarding.admin.password')" :hint="__('onboarding.admin.password_hint')" autocomplete="new-password" />
                    <x-ui.input name="owner_password_confirmation" type="password" :label="__('onboarding.admin.password_confirm')" autocomplete="new-password" />
                </div>
                @if (! empty($draft['owner_password_hash']))
                    <p class="mt-3 text-xs text-ink-subtle">{{ __('onboarding.admin.password_saved') }}</p>
                @endif
                @break

            @case('modules')
                @php $selected = $v('modules', $selectedIndustry?->recommendedModules() ?? []); @endphp
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($catalogue as $m)
                        <label class="flex items-start gap-3 rounded-lg border border-line p-3 {{ $m->is_core ? 'opacity-80' : 'cursor-pointer hover:bg-surface-sunken' }}">
                            <input type="checkbox" name="modules[]" value="{{ $m->key }}" class="mt-0.5 size-4 accent-[var(--brand-primary)]" @checked($m->is_core || in_array($m->key, $selected, true)) @disabled($m->is_core)>
                            <span class="min-w-0">
                                <span class="block text-sm font-medium">{{ $m->name }}</span>
                                @if ($m->dependencyKeys())<span class="block text-xs text-ink-subtle">{{ __('onboarding.modules.requires', ['modules' => implode(', ', $m->dependencyKeys())]) }}</span>@endif
                                @if ($m->is_core)<span class="badge mt-1 bg-brand/10 text-brand">{{ __('onboarding.modules.core') }}</span>@elseif (! $m->is_available)<span class="badge mt-1 bg-surface-sunken text-ink-subtle">{{ __('onboarding.modules.coming_soon') }}</span>@endif
                            </span>
                        </label>
                    @endforeach
                </div>
                @break

            @case('license')
                <fieldset class="space-y-2" x-data="{ s: @js($v('status', 'trial')) }">
                    <legend class="text-sm font-medium">{{ __('onboarding.license.status') }}</legend>
                    @foreach (['trial', 'active', 'pending'] as $s)
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="status" value="{{ $s }}" x-model="s" class="accent-[var(--brand-primary)]"> {{ __('onboarding.license.statuses.'.$s) }}</label>
                    @endforeach
                    <div x-show="s === 'trial'" class="max-w-xs pt-2">
                        <x-ui.input name="trial_days" type="number" min="1" max="365" :label="__('onboarding.license.trial_days')" :value="$v('trial_days', 14)" />
                    </div>
                </fieldset>
                @if ($plans->isNotEmpty())
                    <x-ui.select name="plan_id" :label="__('onboarding.license.plan')" :hint="__('onboarding.license.plan_help')" :value="$v('plan_id')" class="max-w-md"
                        :placeholder="__('onboarding.license.no_plan')"
                        :options="$plans->mapWithKeys(fn ($p) => [$p->id => $p->name.' — '.money($p->price_minor, $p->currency).' / '.__('billing.intervals.'.$p->billing_interval)])->all()" />
                @endif
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['max_employees', 'max_admins', 'max_branches', 'storage_limit_mb'] as $f)
                        <x-ui.input :name="$f" type="number" min="1" :label="__('onboarding.license.'.$f)" :value="$v($f)" />
                    @endforeach
                </div>
                <p class="text-xs text-ink-subtle">{{ __('onboarding.license.blank_help') }}</p>
                @break

            @case('regional')
                @include('platform.onboarding._regional', ['values' => $draft])
                @break

            @case('policy')
                @php $policy = $v('hr_policy', ['template_key' => $draft['industry_key'] ?? null, 'apply' => $policyParts]); @endphp
                <div class="max-w-md space-y-1.5">
                    <label for="policy-template" class="block text-sm font-medium">{{ __('onboarding.policy.template') }}</label>
                    <select id="policy-template" name="hr_policy[template_key]" class="field">
                        @foreach ($industries as $i)<option value="{{ $i->key }}" @selected(($policy['template_key'] ?? null) === $i->key)>{{ $i->name }}</option>@endforeach
                    </select>
                </div>
                <fieldset>
                    <legend class="text-sm font-medium">{{ __('onboarding.policy.parts') }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($policyParts as $part)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="hr_policy[apply][]" value="{{ $part }}" class="size-4 accent-[var(--brand-primary)]" @checked(in_array($part, $policy['apply'] ?? [], true))> {{ __('onboarding.policy_parts.'.$part) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                @break

            @case('domain')
                <fieldset class="space-y-2" x-data="{ t: @js($v('domain_type', 'none')) }">
                    <label class="flex items-center gap-2 text-sm"><input type="radio" name="domain_type" value="none" x-model="t" class="accent-[var(--brand-primary)]"> {{ __('onboarding.domain.none', ['url' => url(config('hrms.tenant_path_prefix').'/'.($draft['slug'] ?? ''))]) }}</label>
                    @if ($subdomainBase)
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="domain_type" value="subdomain" x-model="t" class="accent-[var(--brand-primary)]"> {{ __('onboarding.domain.subdomain', ['base' => $subdomainBase]) }}</label>
                    @else
                        <p class="ps-6 text-xs text-ink-subtle">{{ __('onboarding.domain.subdomain_unavailable') }}</p>
                    @endif
                    <label class="flex items-center gap-2 text-sm"><input type="radio" name="domain_type" value="custom" x-model="t" class="accent-[var(--brand-primary)]"> {{ __('onboarding.domain.custom') }}</label>
                    <div x-show="t !== 'none'" class="max-w-md pt-2">
                        <x-ui.input name="domain" :label="__('onboarding.domain.domain')" :value="$v('domain')" />
                    </div>
                </fieldset>
                <p class="text-xs text-ink-subtle">{{ __('onboarding.domain.note') }}</p>
                @break

            @case('review')
                <dl class="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                    @php
                        $rows = [
                            [1, __('onboarding.company.name'), $draft['name'] ?? ''],
                            [1, __('onboarding.company.slug'), url(config('hrms.tenant_path_prefix').'/'.($draft['slug'] ?? ''))],
                            [2, __('tenants.overview.industry'), $summary['industry']],
                            [3, __('branding.fields.product_name'), data_get($draft, 'branding.product_name', '—')],
                            [4, __('tenants.overview.owner'), ($draft['owner_name'] ?? '').' · '.($draft['owner_email'] ?? '')],
                            [6, __('onboarding.license.status'), __('tenancy.status.'.($draft['status'] ?? 'active')).(($draft['status'] ?? '') === 'trial' ? ' · '.$draft['trial_days'].'d' : '')],
                            [7, __('onboarding.steps.regional'), implode(' · ', array_filter([$draft['country_code'] ?? null, $draft['timezone'] ?? null, $draft['currency'] ?? null, $draft['locale'] ?? null]))],
                            [8, __('onboarding.policy.template'), data_get($draft, 'hr_policy.template_key', '—').' ('.count(data_get($draft, 'hr_policy.apply', [])).')'],
                            [9, __('onboarding.steps.domain'), $summary['domain'] ?? __('onboarding.review.none')],
                        ];
                    @endphp
                    @foreach ($rows as [$s, $label, $value])
                        <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
                            <div><dt class="text-xs text-ink-subtle">{{ $label }}</dt><dd class="mt-0.5">{{ $value }}</dd></div>
                            <a href="{{ route('platform.onboarding.show', $s) }}" class="text-xs font-medium text-brand hover:underline">{{ __('onboarding.review.edit') }}</a>
                        </div>
                    @endforeach
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-ink-subtle">{{ __('onboarding.steps.modules') }} ({{ count($summary['modules']) }})</dt>
                        <dd class="mt-1 flex flex-wrap gap-1.5">@foreach ($summary['modules'] as $mod)<span class="badge bg-surface-sunken text-ink-muted">{{ $mod }}</span>@endforeach</dd>
                    </div>
                </dl>
                @break
        @endswitch

        <div class="flex items-center justify-between border-t border-line pt-5">
            @if ($step > 1)
                <a href="{{ route('platform.onboarding.show', $step - 1) }}" class="btn-secondary">{{ __('onboarding.back') }}</a>
            @else <span></span> @endif
            <button type="submit" class="btn-primary">
                @if ($step === $total)<i data-lucide="rocket" class="size-4"></i>{{ __('onboarding.launch') }}@else{{ __('onboarding.next') }}@endif
            </button>
        </div>
    </form>
</x-layouts.platform>
