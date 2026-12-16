@php
    // Errors not tied to a form field (service-level rule violations).
    $generalKeys = ['invoice', 'subscription', 'gateway', 'limit', 'plan', 'coupon', 'module_keys', 'record', 'action', 'workflow', 'general'];
    $general = collect($generalKeys)->flatMap(fn ($k) => $errors->get($k))->unique();
@endphp
@if (session('status'))
    <div role="status" class="flex items-start gap-3 rounded-lg border border-success/20 bg-success/5 px-4 py-3 text-sm text-success"
         x-data="{ open: true }" x-show="open" x-transition>
        <i data-lucide="circle-check" class="mt-0.5 size-4 shrink-0"></i>
        <p class="flex-1">{{ session('status') }}</p>
        <button type="button" class="opacity-70 hover:opacity-100" x-on:click="open = false" aria-label="{{ __('common.close') }}">
            <i data-lucide="x" class="size-4"></i>
        </button>
    </div>
@endif
@if (session('share_link'))
    <div role="status" class="rounded-lg border border-info/20 bg-info/5 px-4 py-3 text-sm" x-data="{ copied: false }">
        <p class="font-medium text-info">{{ __('common.share_link_title') }}</p>
        <p class="mt-1 text-xs text-ink-muted">{{ __('common.share_link_help') }}</p>
        <div class="mt-2 flex flex-col gap-2 sm:flex-row">
            <label for="share-link" class="sr-only">{{ __('common.share_link_title') }}</label>
            <input id="share-link" type="text" readonly value="{{ session('share_link') }}" class="field min-w-0 flex-1 font-mono text-xs" x-ref="link" x-on:focus="$event.target.select()">
            <button type="button" class="btn-secondary" x-on:click="navigator.clipboard?.writeText($refs.link.value); copied = true; setTimeout(() => copied = false, 2000)">
                <i data-lucide="copy" class="size-4"></i><span x-text="copied ? @js(__('common.copied')) : @js(__('common.copy'))">{{ __('common.copy') }}</span>
            </button>
        </div>
    </div>
@endif
@if (session('error') || $general->isNotEmpty())
    <div role="alert" class="flex items-start gap-3 rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">
        <i data-lucide="circle-alert" class="mt-0.5 size-4 shrink-0"></i>
        <ul class="space-y-1">
            @if (session('error'))<li>{{ session('error') }}</li>@endif
            @foreach ($general as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </div>
@endif
@if ($errors->any() && ($showErrors ?? false))
    <div role="alert" class="flex items-start gap-3 rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">
        <i data-lucide="circle-alert" class="mt-0.5 size-4 shrink-0"></i>
        <ul class="space-y-1">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
