@props(['title'])
<x-layouts.app
    :title="$title"
    :nav="\App\Support\Navigation\Navigation::platform()"
    :brand-name="config('hrms.product_name')"
    :badge="__('nav.platform_badge')"
    :home-url="route('platform.home')"
    :account-url="route('platform.account.security')"
    :logout-url="route('platform.logout')"
    :user="auth('platform')->user()">
    {{ $slot }}
</x-layouts.app>
