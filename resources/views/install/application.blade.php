<x-layouts.install :title="__('install.application')" :step="3">
    <form method="POST" action="{{ route('install.finish') }}" class="card space-y-4 p-6" novalidate>@csrf
        <h2 class="font-semibold">{{ __('install.app_section') }}</h2>
        <x-ui.input name="app_name" :label="__('install.fields.app_name')" :value="old('app_name', config('hrms.product_name'))" required />
        <x-ui.input name="app_url" type="url" :label="__('install.fields.app_url')" :value="old('app_url', $url)" required />
        <x-ui.input name="central_domain" :label="__('install.fields.central_domain')" :value="old('central_domain', parse_url($url, PHP_URL_HOST))" :hint="__('install.central_hint')" required />
        <x-ui.input name="mail_from" type="email" :label="__('install.fields.mail_from')" :hint="__('install.mail_hint')" />
        <h2 class="pt-2 font-semibold">{{ __('install.admin_section') }}</h2>
        <p class="text-xs text-ink-subtle">{{ __('install.admin_help') }}</p>
        <x-ui.input name="admin_name" :label="__('install.fields.admin_name')" required />
        <x-ui.input name="admin_email" type="email" :label="__('install.fields.admin_email')" autocomplete="username" required />
        <x-ui.input name="admin_password" type="password" :label="__('install.fields.admin_password')" autocomplete="new-password" :hint="__('install.password_hint')" required />
        <x-ui.input name="admin_password_confirmation" type="password" :label="__('install.fields.admin_password_confirmation')" autocomplete="new-password" required />
        <button class="btn-primary">{{ __('install.finish') }}</button>
    </form>
</x-layouts.install>
