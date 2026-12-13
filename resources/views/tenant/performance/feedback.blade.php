<x-layouts.tenant :title="__('performance.feedback.on', ['name' => $fb->review->employee->display_name])">
    <x-ui.page-header :title="__('performance.feedback.on', ['name' => $fb->review->employee->display_name])"
        :subtitle="$fb->review->cycle->name.' · '.__('performance.feedback.relationships.'.$fb->relationship)" />

    @if ($fb->status === 'pending' && $fb->review->cycle->status === 'active')
        <form method="POST" action="{{ route('tenant.performance.feedback.submit', $fb->id) }}" class="card max-w-2xl space-y-4 p-6" novalidate>@csrf
            <p class="text-xs text-ink-subtle">{{ __('performance.feedback.private_note', ['anon' => $fb->review->cycle->feedback_anonymous ? __('performance.feedback.anon_suffix') : '']) }}</p>
            <x-ui.select name="rating" :label="__('performance.feedback.rating')" :options="$scale" :value="old('rating')" placeholder="—" required />
            <x-ui.textarea name="strengths" :label="__('performance.feedback.strengths')" rows="5" required />
            <x-ui.textarea name="improvements" :label="__('performance.feedback.improvements')" rows="5" />
            @error('action')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary">{{ __('performance.feedback.submit') }}</button>
                <button name="action" value="decline" class="btn-secondary" formnovalidate>{{ __('performance.feedback.decline') }}</button>
            </div>
        </form>
    @else
        <p class="card p-6 text-sm text-ink-muted">{{ __('performance.feedback.statuses.'.$fb->status) }}</p>
    @endif
</x-layouts.tenant>
