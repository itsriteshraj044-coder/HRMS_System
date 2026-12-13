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
