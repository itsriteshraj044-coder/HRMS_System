@php
    $tabs = array_filter([
        'overview' => [route('platform.tenants.show', $tenant), 'platform.tenants.show', true],
        'domains' => [route('platform.tenants.domains.index', $tenant), 'platform.tenants.domains.*', auth('platform')->user()->can('tenants.view')],
        'branding' => [route('platform.tenants.branding.edit', $tenant), 'platform.tenants.branding.*', auth('platform')->user()->can('tenants.branding')],
        'subscription' => [route('platform.tenants.subscription', $tenant), 'platform.tenants.subscription*', true],
        'modules' => [route('platform.tenants.modules.edit', $tenant), 'platform.tenants.modules.*', true],
        'edit' => [route('platform.tenants.edit', $tenant), 'platform.tenants.edit', auth('platform')->user()->can('tenants.update')],
    ], fn ($t) => $t[2]);
@endphp
<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0">
        <p class="text-sm text-ink-subtle"><a href="{{ route('platform.tenants.index') }}" class="hover:text-brand">{{ __('tenants.title') }}</a> /</p>
        <h1 class="flex flex-wrap items-center gap-3 text-2xl font-semibold tracking-tight">{{ $tenant->name }} <x-ui.tenant-status :status="$tenant->status" /></h1>
    </div>
</div>
<nav class="-mx-4 overflow-x-auto border-b border-line px-4 sm:mx-0 sm:px-0" aria-label="{{ $tenant->name }}">
    <ul class="flex gap-1">
        @foreach ($tabs as $key => [$url, $pattern])
            @php $active = request()->routeIs($pattern); @endphp
            <li>
                <a href="{{ $url }}" @if ($active) aria-current="page" @endif
                   class="inline-block whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium {{ $active ? 'border-brand text-brand' : 'border-transparent text-ink-muted hover:text-ink' }}">{{ __('tenants.tabs.'.$key) }}</a>
            </li>
        @endforeach
    </ul>
</nav>
