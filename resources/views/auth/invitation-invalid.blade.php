<x-layouts.auth :area="$area" :title="__('auth.invitation.invalid_title')">
    <span class="grid size-11 place-items-center rounded-xl bg-warning/10 text-warning"><i data-lucide="mail" class="size-5"></i></span>
    <h1 class="mt-4 text-2xl font-semibold tracking-tight">{{ __('auth.invitation.invalid_title') }}</h1>
    <p class="mt-2 text-sm text-ink-muted">{{ __('auth.invitation.invalid_body') }}</p>
    <a href="{{ $area->route('login') }}" class="btn-secondary mt-6">{{ __('auth.forgot.back') }}</a>
</x-layouts.auth>
