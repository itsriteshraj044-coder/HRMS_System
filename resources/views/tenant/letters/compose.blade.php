<x-layouts.tenant :title="__('letters.compose_title', ['name' => $employee->display_name])">
    <x-ui.page-header :title="__('letters.compose_title', ['name' => $employee->display_name])" :subtitle="__('letters.compose_help')">
        <x-slot:actions><a href="{{ route('tenant.letters.index') }}" class="btn-secondary">{{ __('letters.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    @if ($letter?->purpose)<p class="card p-4 text-sm"><span class="text-ink-muted">{{ __('letters.purpose') }}:</span> {{ $letter->purpose }}</p>@endif
    <form method="POST" action="{{ route('tenant.letters.issue') }}" class="card space-y-4 p-6" novalidate>@csrf
        @if ($letter)<input type="hidden" name="letter" value="{{ $letter->public_id }}">@endif
        <input type="hidden" name="employee_id" value="{{ $employee->id }}">
        <input type="hidden" name="letter_template_id" value="{{ $template->id }}">
        <x-ui.input name="title" :label="__('letters.letter_title')" :value="old('title', $template->name)" required />
        <x-ui.textarea name="body" :label="__('letters.body')" :value="old('body', $body)" rows="18" required />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="visible_to_employee" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('letters.visible_to_employee') }}</label>
        <button class="btn-primary">{{ __('letters.issue') }}</button>
    </form>
</x-layouts.tenant>
