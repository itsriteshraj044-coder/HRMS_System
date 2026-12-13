<x-layouts.tenant :title="__('documents.employee_docs', ['name' => $employee->display_name])">
    <x-ui.page-header :title="__('documents.employee_docs', ['name' => $employee->display_name])">
        <x-slot:actions><a href="{{ route('tenant.employees.show', $employee) }}" class="btn-secondary">{{ __('lifecycle.employee') }}</a></x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @forelse ($documents as $d)
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                        <div>
                            <a href="{{ route('tenant.documents.show', $d) }}" class="font-medium text-brand hover:underline">{{ $d->title }}</a>
                            <p class="text-xs text-ink-subtle">{{ __('documents.categories.'.$d->category) }} · {{ __('documents.version', ['n' => $d->version]) }}
                                @unless ($d->visible_to_employee) · {{ __('documents.hidden_from_employee') }}@endunless</p>
                        </div>
                        @if ($d->expires_on)<span class="text-xs {{ $d->isExpired() ? 'text-danger' : 'text-ink-subtle' }}">{{ $d->isExpired() ? __('documents.expired', ['date' => $d->expires_on->toFormattedDateString()]) : __('documents.expires', ['date' => $d->expires_on->toFormattedDateString()]) }}</span>@endif
                    </li>
                @empty
                    <li class="p-10 text-center text-sm text-ink-subtle">{{ __('documents.none') }}</li>
                @endforelse
            </ul>
        </div>
        @if ($canManage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('documents.upload_for', ['name' => $employee->display_name]) }}</h2>
                <form method="POST" action="{{ route('tenant.documents.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>@csrf
                    <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                    @include('tenant.documents.partials.upload-fields', ['forEmployee' => true])
                    <button class="btn-primary w-full">{{ __('documents.upload') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
