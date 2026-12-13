<x-layouts.tenant :title="__('prejoin.settings')">
    <x-ui.page-header :title="__('prejoin.settings')">
        <x-slot:actions><a href="{{ route('tenant.recruitment.index') }}" class="btn-secondary">{{ __('recruitment.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    <form method="POST" action="{{ route('tenant.recruitment.settings.save') }}" class="card max-w-2xl space-y-4 p-6" novalidate>@csrf @method('PUT')
        <x-ui.textarea name="documents" :label="__('prejoin.settings_documents')" :value="implode(\"\n\", $settings['documents'])" rows="5" />
        <x-ui.textarea name="instructions" :label="__('prejoin.settings_instructions')" :value="$settings['instructions']" rows="5" />
        <x-ui.input name="retention_days" type="number" min="30" :label="__('prejoin.settings_retention')" :value="$settings['retention_days']" :hint="__('prejoin.settings_retention_help')" />
        <button class="btn-primary">{{ __('common.save') }}</button>
    </form>
</x-layouts.tenant>
