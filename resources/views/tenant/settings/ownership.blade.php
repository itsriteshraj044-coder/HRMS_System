<x-layouts.tenant :title="__('nav.ownership')">
    <x-ui.page-header :title="__('tenants.actions.transfer')" :subtitle="__('ownership.subtitle')" />

    @if ($candidates->isEmpty())
        <p class="card p-6 text-sm text-ink-muted">{{ __('ownership.no_candidates') }}</p>
    @else
        <form method="POST" action="{{ route('tenant.settings.ownership.update') }}" class="card max-w-xl space-y-5 p-6" novalidate>
            @csrf
            <div class="space-y-1.5">
                <label for="membership_id" class="block text-sm font-medium">{{ __('tenants.actions.transfer_to') }}</label>
                <select id="membership_id" name="membership_id" class="field" required>
                    @foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->user->name }} ({{ $c->user->email }})</option>@endforeach
                </select>
                @error('membership') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <p class="rounded-lg bg-warning/5 px-3 py-2 text-sm text-warning">{{ __('ownership.warning') }}</p>
            <x-ui.input name="password" type="password" :label="__('account.mfa.confirm_password')" autocomplete="current-password" required />
            <button class="btn-primary">{{ __('tenants.actions.transfer') }}</button>
        </form>
    @endif
</x-layouts.tenant>
