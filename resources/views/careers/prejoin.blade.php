@php $f = fn ($k) => __('prejoin.fields.'.$k); $d = fn ($k) => old($k, $data[$k] ?? null); @endphp
<x-layouts.public :tenant="$tenant" :title="__('prejoin.title').' — '.$tenant->name">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('prejoin.title') }}</h1>
        <p class="mt-1 text-ink-muted">{{ __('prejoin.welcome', ['name' => $offer->application->candidate->first_name, 'date' => $offer->joining_date->toFormattedDateString()]) }}</p>
        <p class="mt-1 text-xs text-ink-subtle">{{ $offer->application->opening->title }} · {{ __('prejoin.private_note') }}</p>
    </div>

    @if ($settings['instructions'])
        <section class="card p-6"><h2 class="font-semibold">{{ __('prejoin.instructions') }}</h2><p class="mt-2 whitespace-pre-line text-sm">{{ $settings['instructions'] }}</p></section>
    @endif

    <form method="POST" action="{{ route('tenant.prejoin.save', $token) }}" class="card grid gap-4 p-6 sm:grid-cols-2" novalidate>@csrf
        <h2 class="font-semibold sm:col-span-2">{{ __('prejoin.details') }}
            @if ($offer->prejoin_submitted_at)<span class="ms-2 text-xs font-normal text-success">{{ __('prejoin.submitted_on', ['date' => $offer->prejoin_submitted_at->toFormattedDateString()]) }}</span>@endif</h2>
        <x-ui.input name="phone" type="tel" :label="$f('phone')" :value="$d('phone')" autocomplete="tel" required />
        <x-ui.input name="personal_email" type="email" :label="$f('personal_email')" :value="$d('personal_email') ?? $offer->application->candidate->email" autocomplete="email" />
        <x-ui.input name="date_of_birth" type="date" :label="$f('date_of_birth')" :value="$d('date_of_birth')" autocomplete="bday" required />
        <x-ui.select name="gender" :label="$f('gender')" :options="__('employees.genders')" :value="$d('gender')" placeholder="—" />
        <div class="sm:col-span-2"><x-ui.textarea name="current_address" :label="$f('current_address')" :value="$d('current_address')" rows="2" required /></div>
        <div class="sm:col-span-2"><x-ui.textarea name="permanent_address" :label="$f('permanent_address')" :value="$d('permanent_address')" rows="2" /></div>
        <x-ui.input name="emergency_name" :label="$f('emergency_name')" :value="$d('emergency_name')" required />
        <x-ui.input name="emergency_relation" :label="$f('emergency_relation')" :value="$d('emergency_relation')" />
        <x-ui.input name="emergency_phone" type="tel" :label="$f('emergency_phone')" :value="$d('emergency_phone')" required />
        <div class="sm:col-span-2">
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1 accent-[var(--brand-primary)]" required> {{ __('prejoin.confirm') }}</label>
            @error('confirm')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2"><button class="btn-primary">{{ __('prejoin.save') }}</button></div>
    </form>

    <section class="card p-6" aria-labelledby="docs-h">
        <h2 id="docs-h" class="font-semibold">{{ __('prejoin.documents') }}</h2>
        @if ($settings['documents'])
            <p class="mt-1 text-sm text-ink-muted">{{ __('prejoin.requested') }} {{ implode(', ', $settings['documents']) }}</p>
        @endif
        <ul class="mt-3 divide-y divide-line text-sm">
            @foreach ($offer->prejoinDocuments as $doc)
                <li class="flex items-center justify-between py-2"><span>{{ $doc->label }} <span class="text-xs text-ink-subtle">· {{ number_format($doc->size / 1024) }} KB</span></span>
                    <form method="POST" action="{{ route('tenant.prejoin.remove', [$token, $doc->id]) }}">@csrf @method('DELETE')<button class="text-xs text-danger hover:underline">{{ __('prejoin.remove') }}</button></form></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('tenant.prejoin.upload', $token) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 sm:grid-cols-3 sm:items-end" novalidate>@csrf
            <div>
                <label for="pl" class="label">{{ __('prejoin.document_label') }}</label>
                <input id="pl" name="label" list="doc-list" class="field" required>
                <datalist id="doc-list">@foreach ($settings['documents'] as $l)<option value="{{ $l }}">@endforeach</datalist>
            </div>
            <div><label for="pf" class="label">{{ __('prejoin.file') }}</label><input id="pf" type="file" name="file" class="field py-1.5" required></div>
            <button class="btn-secondary">{{ __('prejoin.upload') }}</button>
        </form>
        @error('file')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
    </section>
</x-layouts.public>
