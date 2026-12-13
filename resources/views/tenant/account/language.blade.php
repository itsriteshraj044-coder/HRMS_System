<x-layouts.tenant :title="__('portal.language_title')">
    <x-ui.page-header :title="__('portal.language_title')" :subtitle="__('portal.language_help')" />
    <form method="POST" action="{{ route('tenant.account.language.update') }}" class="card max-w-md space-y-3 p-6">@csrf @method('PUT')
        <fieldset class="space-y-2">
            <legend class="sr-only">{{ __('portal.language_title') }}</legend>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="locale" value="" @checked(! $current) class="accent-[var(--brand-primary)]"> {{ __('portal.workspace_default') }}</label>
            @foreach ($locales as $code => $label)
                <label class="flex items-center gap-2 text-sm" lang="{{ $code }}"><input type="radio" name="locale" value="{{ $code }}" @checked($current === $code) class="accent-[var(--brand-primary)]"> {{ $label }}</label>
            @endforeach
        </fieldset>
        <button class="btn-primary">{{ __('common.save') }}</button>
    </form>
</x-layouts.tenant>
