<x-layouts.tenant :title="$submission->form->title">
    <x-ui.page-header :title="$submission->form->title" :subtitle="$submission->employee->display_name.' · '.$submission->created_at->toDayDateTimeString()">
        <x-slot:actions>
            @if ($instance)<a href="{{ route('tenant.workflows.show', $instance->id) }}" class="btn-secondary">{{ __('forms.view_approval') }}</a>@endif
            @include('partials.claim-status', ['status' => $submission->status, 'label' => __('forms.statuses.'.$submission->status)])
        </x-slot:actions>
    </x-ui.page-header>
    <section class="card max-w-2xl p-6">
        <dl class="space-y-3 text-sm">
            @foreach ($submission->form->fields as $f)
                @php $val = $submission->data[$f['key']] ?? null; @endphp
                <div><dt class="text-ink-muted">{{ $f['label'] }}</dt><dd class="whitespace-pre-line">{{ is_bool($val) ? ($val ? __('common.yes') : __('common.no')) : ($val ?? '—') }}</dd></div>
            @endforeach
        </dl>
    </section>
</x-layouts.tenant>
