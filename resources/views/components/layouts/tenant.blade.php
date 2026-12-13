@props(['title'])
@php
    $tenant = app(\App\Support\Tenancy\TenantContext::class)->get();
    $tenant->loadMissing('branding');
    $authUser = auth('web')->user();
    $unread = $authUser ? $authUser->unreadNotifications()->where('tenant_id', $tenant->id)->count() : 0;
    $menuLinks = array_values(array_filter([
        ['label' => __('nav.notifications'), 'url' => route('tenant.notifications.index'), 'icon' => 'bell'],
        ['label' => __('nav.language'), 'url' => route('tenant.account.language'), 'icon' => 'languages'],
        $authUser?->can('api.access') ? ['label' => __('nav.api_tokens'), 'url' => route('tenant.account.api-tokens'), 'icon' => 'key-round'] : null,
    ]));
@endphp
<x-layouts.app
    :title="$title"
    :nav="\App\Support\Navigation\Navigation::tenant()"
    :brand-name="$tenant->branding?->product_name ?? $tenant->name"
    :branding="$tenant->branding"
    :logo-url="\App\Support\Theme\BrandingAssets::url($tenant, $tenant->branding, 'logo_dark') ?? \App\Support\Theme\BrandingAssets::url($tenant, $tenant->branding, 'logo')"
    :favicon="\App\Support\Theme\BrandingAssets::url($tenant, $tenant->branding, 'favicon')"
    :home-url="route('tenant.dashboard')"
    :account-url="route('tenant.account.security')"
    :logout-url="route('tenant.logout')"
    :user="$authUser"
    :notifications-url="route('tenant.notifications.index')"
    :unread="$unread"
    :manifest-url="route('tenant.manifest')"
    :menu-links="$menuLinks">
    @if ($tenant->status === \App\Enums\TenantStatus::Expired)
        <div role="alert" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-danger/30 bg-danger/5 px-4 py-3 text-sm text-danger">
            <span>{{ __('billing.expired.banner') }}</span>
            @can('company.billing.view')<a href="{{ route('tenant.billing.index') }}" class="font-medium underline">{{ __('billing.expired.view_billing') }}</a>@endcan
        </div>
    @endif
    {{ $slot }}
</x-layouts.app>
