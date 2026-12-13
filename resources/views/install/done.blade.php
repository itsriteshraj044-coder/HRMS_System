<x-layouts.install :title="__('install.done')" :step="4">
    <section class="card space-y-3 p-6 text-sm">
        <p class="font-medium text-success">{{ __('install.done_line') }}</p>
        <h2 class="pt-2 font-semibold">{{ __('install.next_steps') }}</h2>
        <ol class="list-decimal space-y-2 ps-5">
            <li>{{ __('install.next_cron') }}<br><code class="mt-1 block break-all rounded bg-surface-sunken p-2 text-xs">* * * * * cd {{ base_path() }} && php artisan schedule:run >> /dev/null 2>&1</code></li>
            <li>{{ __('install.next_mail') }}</li>
            <li>{{ __('install.next_mfa') }}</li>
            <li>{{ __('install.next_doctor') }}</li>
        </ol>
        <a href="{{ route('platform.login') }}" class="btn-primary mt-2 inline-flex">{{ __('install.go_admin') }}</a>
    </section>
</x-layouts.install>
