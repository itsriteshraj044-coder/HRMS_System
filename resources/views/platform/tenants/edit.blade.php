<x-layouts.platform :title="__('tenants.edit_title')">
    @include('platform.tenants._tabs')

    <form method="POST" action="{{ route('platform.tenants.update', $tenant) }}" class="space-y-6" novalidate>
        @csrf @method('PUT')
        <section class="card grid gap-5 p-6 sm:grid-cols-2">
            <x-ui.input name="name" :label="__('onboarding.company.name')" :value="$tenant->name" required />
            <div class="space-y-1.5">
                <p class="text-sm font-medium">{{ __('onboarding.company.slug') }}</p>
                <p class="rounded-lg bg-surface-sunken px-3 py-2.5 text-sm text-ink-muted">{{ $tenant->slug }}</p>
                <p class="text-xs text-ink-subtle">{{ __('tenants.slug_immutable') }}</p>
            </div>
            <x-ui.input name="legal_name" :label="__('onboarding.company.legal_name')" :value="$tenant->legal_name" />
            <x-ui.input name="email" type="email" :label="__('onboarding.company.email')" :value="$tenant->email" />
            <x-ui.input name="phone" :label="__('onboarding.company.phone')" :value="$tenant->phone" />
            <x-ui.input name="website" type="url" :label="__('onboarding.company.website')" :value="$tenant->website" />
            <div class="space-y-1.5 sm:col-span-2">
                <label for="address" class="block text-sm font-medium">{{ __('onboarding.company.address') }}</label>
                <textarea id="address" name="address" rows="2" class="field">{{ old('address', $tenant->address) }}</textarea>
            </div>
            <div class="space-y-1.5">
                <label for="industry_id" class="block text-sm font-medium">{{ __('tenants.overview.industry') }}</label>
                <select id="industry_id" name="industry_id" class="field">
                    <option value="">—</option>
                    @foreach ($industries as $i)<option value="{{ $i->id }}" @selected(old('industry_id', $tenant->industry_id) == $i->id)>{{ $i->name }}</option>@endforeach
                </select>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('onboarding.steps.regional') }}</h2>
            <div class="mt-5">@include('platform.onboarding._regional', ['values' => $tenant->toArray()])</div>
        </section>

        <section class="card p-6">
            <h2 class="font-semibold">{{ __('onboarding.steps.license') }}</h2>
            <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['max_employees', 'max_admins', 'max_branches', 'storage_limit_mb'] as $f)
                    <x-ui.input :name="$f" type="number" min="1" :label="__('onboarding.license.'.$f)" :value="$tenant->{$f}" />
                @endforeach
                <x-ui.input name="trial_ends_at" type="date" :label="__('tenants.overview.trial_ends')" :value="$tenant->trial_ends_at?->format('Y-m-d')" />
            </div>
            <p class="mt-3 text-xs text-ink-subtle">{{ __('onboarding.license.blank_help') }}</p>
        </section>

        <button type="submit" class="btn-primary">{{ __('tenants.save') }}</button>
    </form>
</x-layouts.platform>
