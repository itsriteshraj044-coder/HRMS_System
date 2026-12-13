<x-layouts.tenant :title="$document->title">
    <x-ui.page-header :title="$document->title" :subtitle="collect([__('documents.categories.'.$document->category), __('documents.version', ['n' => $document->version]), $document->employee?->display_name, $document->uploadedBy ? __('documents.uploaded_by', ['name' => $document->uploadedBy->name]) : null])->filter()->implode(' · ')">
        <x-slot:actions>
            <a href="{{ route('tenant.documents.download', ['document' => $document, 'inline' => 1]) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('documents.view') }}</a>
            <a href="{{ route('tenant.documents.download', $document) }}" class="btn-primary"><i data-lucide="download" class="size-4"></i>{{ __('documents.download') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                @if ($document->description)<p class="whitespace-pre-line text-sm">{{ $document->description }}</p>@endif
                @if ($document->expires_on)<p class="mt-2 text-sm {{ $document->isExpired() ? 'text-danger' : 'text-ink-muted' }}">{{ $document->isExpired() ? __('documents.expired', ['date' => $document->expires_on->toFormattedDateString()]) : __('documents.expires', ['date' => $document->expires_on->toFormattedDateString()]) }}</p>@endif
                @if ($document->requires_acknowledgement && $me && ($document->employee_id === null || $document->employee_id === $me->id))
                    <div class="mt-4 rounded-lg border border-line p-4">
                        @if ($acknowledged)
                            <p class="text-sm text-success">{{ __('documents.acknowledged_badge') }}</p>
                        @else
                            <form method="POST" action="{{ route('tenant.documents.acknowledge', $document) }}">@csrf<button class="btn-primary">{{ __('documents.acknowledge') }}</button></form>
                        @endif
                    </div>
                @endif
                @if ($ackCount !== null && $audience !== null)
                    <p class="mt-4 text-sm text-ink-muted">{{ __('documents.ack_progress', ['count' => $ackCount, 'total' => $audience]) }}</p>
                    @if ($pending->isNotEmpty())
                        <details class="mt-2 text-sm"><summary class="cursor-pointer text-ink-muted">{{ __('documents.pending') }} ({{ $pending->count() }})</summary><p class="mt-2 text-xs text-ink-subtle">{{ $pending->implode(', ') }}</p></details>
                    @endif
                @endif
            </section>

            @if ($canManage)
                <section class="card p-6" aria-labelledby="ver-h">
                    <h2 id="ver-h" class="font-semibold">{{ __('documents.versions') }}</h2>
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @foreach ($document->versions as $v)
                            <li class="flex justify-between py-2"><span>{{ __('documents.version', ['n' => $v->version]) }} · {{ $v->created_at?->toFormattedDateString() }} · {{ number_format($v->size / 1024, 0) }} KB</span>
                                <a href="{{ route('tenant.documents.download', [$document, $v->version]) }}" class="text-brand hover:underline">{{ __('documents.download') }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        @if ($canManage)
            <div class="space-y-6">
                <section class="card p-6">
                    <h2 class="font-semibold">{{ __('documents.new_version') }}</h2>
                    <form method="POST" action="{{ route('tenant.documents.version', $document) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>@csrf
                        <label for="nv" class="sr-only">{{ __('documents.fields.file') }}</label>
                        <input id="nv" type="file" name="file" class="field py-1.5" required>
                        @error('file')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        <button class="btn-secondary w-full">{{ __('documents.new_version') }}</button>
                    </form>
                </section>
                <form method="POST" action="{{ route('tenant.documents.destroy', $document) }}" class="card p-6">@csrf @method('DELETE')
                    <button class="btn-danger w-full">{{ __('documents.delete') }}</button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.tenant>
