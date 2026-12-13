<x-layouts.tenant :title="__('employees.import_page.title')">
    <x-ui.page-header :title="__('employees.import_page.title')" />
    <p class="max-w-3xl text-sm text-ink-muted">{{ __('employees.import_page.help', ['columns' => implode(', ', $columns)]) }}</p>

    @if (session('import_errors'))
        <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">
            <p class="font-medium">{{ __('employees.import_page.errors') }}</p>
            <ul class="mt-2 list-disc space-y-1 ps-5">@foreach (session('import_errors') as $err)<li>{{ $err }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('tenant.employees.import.store') }}" enctype="multipart/form-data" class="card max-w-xl space-y-4 p-6" novalidate>
        @csrf
        <div class="space-y-1.5">
            <label for="f-file" class="label">{{ __('employees.import_page.file') }}</label>
            <input id="f-file" type="file" name="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="field py-1.5" required>
            @error('file')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        </div>
        <code class="block overflow-x-auto rounded bg-surface-sunken p-3 text-xs">{{ implode(',', $columns) }}</code>
        <button class="btn-primary">{{ __('employees.import_page.submit') }}</button>
    </form>
</x-layouts.tenant>
