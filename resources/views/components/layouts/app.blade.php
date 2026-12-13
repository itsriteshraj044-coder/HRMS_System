@props(['title', 'nav', 'brandName', 'branding' => null, 'logoutUrl', 'homeUrl', 'badge' => null, 'accountUrl', 'logoUrl' => null, 'favicon' => null,
    'notificationsUrl' => null, 'unread' => 0, 'manifestUrl' => null, 'menuLinks' => []])
@php
    $user = $attributes->get('user');
    $initials = collect(explode(' ', trim($user?->name ?? '?')))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<x-layouts.base :title="$title" :branding="$branding" :product-name="$brandName" :favicon="$favicon">
    @if ($manifestUrl)
        <x-slot:head>
            <link rel="manifest" href="{{ $manifestUrl }}">
            <meta name="theme-color" content="{{ $branding?->primary_color ?? '#4F46E5' }}">
            <link rel="apple-touch-icon" href="{{ $favicon ?? asset('icons/icon.svg') }}">
            <meta name="hrms-sw" content="{{ asset('sw.js') }}">
        </x-slot:head>
    @endif
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 btn-secondary">{{ __('nav.skip') }}</a>
    <div class="min-h-full" x-data="{ nav: false }" x-on:keydown.escape.window="nav = false">
        {{-- Mobile overlay --}}
        <div class="fixed inset-0 z-30 bg-ink/40 lg:hidden" x-show="nav" x-transition.opacity x-on:click="nav = false" x-cloak></div>

        {{-- Sidebar --}}
        <aside class="fixed inset-y-0 start-0 z-40 flex w-72 -translate-x-full flex-col bg-sidebar text-sidebar-contrast transition-transform duration-200 lg:translate-x-0 rtl:translate-x-full lg:rtl:translate-x-0"
               x-bind:class="nav && '!translate-x-0'" aria-label="{{ __('nav.open_menu') }}">
            <div class="flex h-16 items-center gap-3 px-5">
                <a href="{{ $homeUrl }}" class="flex min-w-0 items-center gap-3">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $brandName }}" class="h-9 max-w-44 object-contain">
                    @else
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand font-semibold text-brand-contrast" aria-hidden="true">
                            {{ mb_strtoupper(mb_substr($brandName, 0, 1)) }}
                        </span>
                        <span class="truncate font-semibold">{{ $brandName }}</span>
                    @endif
                </a>
                @if ($badge)
                    <span class="badge bg-white/10 text-current">{{ $badge }}</span>
                @endif
                <button type="button" class="ms-auto rounded-md p-1.5 opacity-70 hover:opacity-100 lg:hidden" x-on:click="nav = false" aria-label="{{ __('nav.close_menu') }}">
                    <i data-lucide="x" class="size-5"></i>
                </button>
            </div>
            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4">
                @foreach ($nav as $section)
                    <div>
                        @if ($section['label'])
                            <p class="px-3 pb-2 text-xs font-medium uppercase tracking-wider opacity-50">{{ __($section['label']) }}</p>
                        @endif
                        <ul class="space-y-0.5">
                            @foreach ($section['items'] as $item)
                                <li>
                                    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                                       class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition {{ $item['active'] ? 'bg-white/12 font-medium opacity-100' : 'opacity-75 hover:bg-white/6 hover:opacity-100' }}">
                                        <i data-lucide="{{ $item['icon'] }}" class="size-4"></i>
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="lg:ps-72">
            {{-- Top bar --}}
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line bg-surface-raised/90 px-4 backdrop-blur sm:px-6">
                <button type="button" class="rounded-md p-2 text-ink-muted hover:bg-surface-sunken lg:hidden" x-on:click="nav = true" aria-label="{{ __('nav.open_menu') }}">
                    <i data-lucide="menu" class="size-5"></i>
                </button>
                <div class="flex-1"></div>
                @if ($notificationsUrl)
                    <a href="{{ $notificationsUrl }}" class="relative rounded-md p-2 text-ink-muted hover:bg-surface-sunken" aria-label="{{ trans_choice('notifications.bell', $unread, ['count' => $unread]) }}">
                        <i data-lucide="bell" class="size-5"></i>
                        @if ($unread > 0)<span class="absolute end-1 top-1 grid min-w-4 place-items-center rounded-full bg-danger px-1 text-[10px] font-semibold leading-4 text-white">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
                    </a>
                @endif
                <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                    <button type="button" class="flex items-center gap-2 rounded-lg p-1.5 hover:bg-surface-sunken" x-on:click="open = !open" x-bind:aria-expanded="open" aria-haspopup="menu" aria-label="{{ __('nav.user_menu') }}">
                        <span class="grid size-8 place-items-center rounded-full bg-brand/15 text-xs font-semibold text-brand">{{ $initials }}</span>
                        <span class="hidden max-w-40 truncate text-sm font-medium sm:block">{{ $user?->name }}</span>
                        <i data-lucide="chevron-down" class="size-4 text-ink-subtle"></i>
                    </button>
                    <div class="absolute end-0 mt-2 w-60 rounded-xl border border-line bg-surface-raised p-1.5 shadow-[var(--shadow-card)]"
                         x-show="open" x-transition.origin.top.right x-cloak role="menu">
                        <div class="px-3 py-2">
                            <p class="truncate text-sm font-medium">{{ $user?->name }}</p>
                            <p class="truncate text-xs text-ink-subtle">{{ $user?->email }}</p>
                        </div>
                        <a href="{{ $accountUrl }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-surface-sunken" role="menuitem">
                            <i data-lucide="key-round" class="size-4"></i>{{ __('nav.account_security') }}
                        </a>
                        @foreach ($menuLinks as $link)
                            <a href="{{ $link['url'] }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-surface-sunken" role="menuitem">
                                <i data-lucide="{{ $link['icon'] }}" class="size-4"></i>{{ $link['label'] }}
                            </a>
                        @endforeach
                        <form method="POST" action="{{ $logoutUrl }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-danger hover:bg-danger/5" role="menuitem">
                                <i data-lucide="log-out" class="size-4"></i>{{ __('nav.sign_out') }}
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main id="main" class="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6">
                <x-ui.flash />
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
