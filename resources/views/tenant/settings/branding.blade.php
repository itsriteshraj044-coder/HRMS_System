<x-layouts.tenant :title="__('branding.title')">
    <x-ui.page-header :title="__('branding.title')" :subtitle="__('branding.tenant_subtitle')" />
    @error('branding') <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div> @enderror

    @if ($editable === [])
        <p class="card p-6 text-sm text-ink-muted">{{ __('branding.none_editable') }}</p>
    @else
        <form method="POST" action="{{ route('tenant.settings.branding.update') }}" enctype="multipart/form-data" class="space-y-6" novalidate>
            @csrf @method('PUT')
            @include('partials.branding-fields', ['editable' => $editable])
            <button type="submit" class="btn-primary">{{ __('branding.save') }}</button>
        </form>
    @endif
</x-layouts.tenant>
