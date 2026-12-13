{{--
    Shared branding form body.
    $tenant, $branding, $editable (null = platform: everything editable; array = delegated column names)
--}}
@php
    $can = fn (string $field) => $editable === null || in_array($field, $editable, true);
    $assetColumn = fn (string $asset) => \App\Services\Tenancy\BrandingService::ASSETS[$asset][0];
@endphp

@if ($can('product_name'))
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.identity') }}</h2>
        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            <x-ui.input name="product_name" :label="__('branding.fields.product_name')" :value="$branding->product_name" />
        </div>
    </section>
@endif

@php $colours = array_filter(['primary_color', 'secondary_color', 'accent_color', 'sidebar_color'], $can); @endphp
@if ($colours)
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.colours') }}</h2>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($colours as $c)
                <div class="space-y-1.5" x-data="{ v: @js(old($c, $branding->{$c})) }">
                    <label for="{{ $c }}" class="block text-sm font-medium">{{ __('branding.fields.'.$c) }}</label>
                    <div class="flex items-center gap-2">
                        <input type="color" x-model="v" class="h-10 w-12 cursor-pointer rounded-lg border border-line bg-surface-raised p-1" aria-label="{{ __('branding.fields.'.$c) }}">
                        <input id="{{ $c }}" name="{{ $c }}" x-model="v" class="field font-mono uppercase" maxlength="7" pattern="#[0-9A-Fa-f]{6}">
                    </div>
                    @error($c) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </section>
@endif

@php $loginFields = array_filter(['login_heading', 'welcome_message'], $can); @endphp
@if ($loginFields)
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.login') }}</h2>
        <div class="mt-5 grid gap-5">
            @if ($can('login_heading'))<x-ui.input name="login_heading" :label="__('branding.fields.login_heading')" :value="$branding->login_heading" />@endif
            @if ($can('welcome_message'))
                <div class="space-y-1.5">
                    <label for="welcome_message" class="block text-sm font-medium">{{ __('branding.fields.welcome_message') }}</label>
                    <textarea id="welcome_message" name="welcome_message" rows="2" maxlength="500" class="field">{{ old('welcome_message', $branding->welcome_message) }}</textarea>
                </div>
            @endif
        </div>
    </section>
@endif

@php $assets = array_filter(array_keys(\App\Services\Tenancy\BrandingService::ASSETS), fn ($a) => $can($assetColumn($a))); @endphp
@if ($assets)
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.images') }}</h2>
        <p class="mt-1 text-xs text-ink-subtle">{{ __('branding.image_help', ['max' => \App\Services\Tenancy\BrandingService::MAX_KB]) }}</p>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($assets as $asset)
                @php $url = \App\Support\Theme\BrandingAssets::url($tenant, $branding, $asset); @endphp
                <div class="space-y-2 rounded-xl border border-line p-4">
                    <label for="f-{{ $asset }}" class="block text-sm font-medium">{{ __('branding.assets.'.$asset) }}</label>
                    @if ($url)
                        <img src="{{ $url }}" alt="{{ __('branding.assets.'.$asset) }}" class="h-14 max-w-full rounded bg-surface-sunken object-contain p-1">
                        <label class="flex items-center gap-2 text-xs text-ink-muted"><input type="checkbox" name="remove[]" value="{{ $asset }}" class="size-3.5"> {{ __('branding.remove_image') }}</label>
                    @endif
                    <input id="f-{{ $asset }}" type="file" name="{{ $asset }}" accept="{{ $asset === 'favicon' ? 'image/png,image/x-icon' : 'image/png,image/jpeg,image/webp' }}" class="block w-full text-xs file:me-3 file:rounded-md file:border-0 file:bg-surface-sunken file:px-3 file:py-1.5 file:text-sm">
                    @error($asset) <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </section>
@endif

@php $supportFields = array_filter(['support_email', 'support_phone', 'support_url', 'footer_text', 'copyright_text'], $can); @endphp
@if ($supportFields)
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.support') }}</h2>
        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            @foreach ($supportFields as $f)
                <x-ui.input :name="$f" :type="$f === 'support_email' ? 'email' : ($f === 'support_url' ? 'url' : 'text')" :label="__('branding.fields.'.$f)" :value="$branding->{$f}" />
            @endforeach
        </div>
    </section>
@endif

@if ($can('social_links'))
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.social') }}</h2>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (\App\Services\Tenancy\BrandingSanitizer::SOCIAL_NETWORKS as $n)
                <x-ui.input :name="'social_links['.$n.']'" type="url" :label="ucfirst($n)" :value="data_get($branding->social_links, $n)" placeholder="https://" />
            @endforeach
        </div>
    </section>
@endif

@if ($can('terminology'))
    <section class="card p-6">
        <h2 class="font-semibold">{{ __('branding.sections.terminology') }}</h2>
        <p class="mt-1 text-xs text-ink-subtle">{{ __('branding.terms_help') }}</p>
        <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-5">
            @foreach (\App\Services\Tenancy\BrandingSanitizer::TERMS as $t)
                <x-ui.input :name="'terminology['.$t.']'" :label="__('terms.'.$t)" :value="data_get($branding->terminology, $t)" :placeholder="__('terms.'.$t)" />
            @endforeach
        </div>
    </section>
@endif
