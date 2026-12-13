<x-layouts.tenant :title="__('users.invite_title')">
    <x-ui.page-header :title="__('users.invite_title')" :subtitle="__('users.invite_subtitle', ['hours' => config('hrms.invitation_ttl_hours')])" />

    <form method="POST" action="{{ route('tenant.members.store') }}" class="card max-w-2xl space-y-5 p-6" novalidate>
        @csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input name="name" :label="__('users.name')" autocomplete="off" required />
            <x-ui.input name="email" type="email" :label="__('users.email')" autocomplete="off" required />
        </div>
        @include('tenant.members._roles', ['selected' => old('roles', [])])
        <div class="flex gap-2">
            <button type="submit" class="btn-primary"><i data-lucide="mail" class="size-4"></i>{{ __('users.actions.send') }}</button>
            <a href="{{ route('tenant.members.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
