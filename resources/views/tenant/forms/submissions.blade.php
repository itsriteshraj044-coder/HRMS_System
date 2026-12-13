<x-layouts.tenant :title="__('forms.submissions').' — '.$form->title">
    <x-ui.page-header :title="__('forms.submissions').' — '.$form->title">
        <x-slot:actions>
            <a href="{{ route('tenant.forms.index') }}" class="btn-secondary">{{ __('forms.title') }}</a>
            <a href="{{ route('tenant.forms.submissions', ['form' => $form, 'format' => 'csv']) }}" class="btn-secondary"><i data-lucide="download" class="size-4"></i>{{ __('forms.export') }}</a>
        </x-slot:actions>
    </x-ui.page-header>
    <div class="card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="table-head"><tr><th class="px-4 py-3 text-start">{{ __('forms.employee') }}</th><th class="px-4 py-3 text-start">{{ __('forms.submitted_at') }}</th><th class="px-4 py-3 text-start">{{ __('forms.status') }}</th></tr></thead>
            <tbody class="divide-y divide-line">
                @forelse ($submissions as $s)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('tenant.forms.submission', $s) }}" class="text-brand hover:underline">{{ $s->employee->display_name }}</a></td>
                        <td class="px-4 py-3">{{ $s->created_at->toDayDateTimeString() }}</td>
                        <td class="px-4 py-3">@include('partials.claim-status', ['status' => $s->status, 'label' => __('forms.statuses.'.$s->status)])</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-10 text-center text-ink-subtle">{{ __('forms.no_submissions') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $submissions->links() }}
</x-layouts.tenant>
