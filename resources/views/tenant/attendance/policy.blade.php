@php $p = fn ($k) => __('attendance.policy.'.$k); $fl = fn ($k) => __('attendance.policy.fields.'.$k); @endphp
<x-layouts.tenant :title="$p('title')">
    <x-ui.page-header :title="$p('title')" :subtitle="$p('subtitle')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('tenant.attendance.policy.save') }}" class="card space-y-4 p-6" novalidate>@csrf @method('PUT')
            <fieldset class="space-y-2">
                <legend class="font-semibold">{{ $p('mode') }}</legend>
                @foreach (__('attendance.policy.modes') as $k => $label)
                    <label class="flex items-start gap-2 text-sm"><input type="radio" name="mode" value="{{ $k }}" @checked($settings['mode'] === $k) class="mt-1 accent-[var(--brand-primary)]"> {{ $label }}</label>
                @endforeach
                @error('mode')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>
            <h2 class="pt-2 font-semibold">{{ $p('overtime') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.input name="ot_min_minutes" type="number" min="0" :label="$p('ot_min_minutes')" :value="$settings['ot_min_minutes']" />
                <x-ui.input name="ot_round_minutes" type="number" min="0" :label="$p('ot_round_minutes')" :value="$settings['ot_round_minutes']" />
                <x-ui.select name="ot_round_mode" :label="$p('ot_round_mode')" :options="__('attendance.policy.round_modes')" :value="$settings['ot_round_mode']" />
            </div>
            <button class="btn-primary">{{ $p('save') }}</button>
        </form>

        <section class="card p-6" aria-labelledby="imp-h">
            <h2 id="imp-h" class="font-semibold">{{ __('attendance.import.title') }}</h2>
            <p class="mt-1 text-xs text-ink-subtle">{{ __('attendance.import.help') }}</p>
            <form method="POST" action="{{ route('tenant.attendance.import') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-end gap-3" novalidate>@csrf
                <div class="flex-1"><label for="bio" class="label">{{ __('attendance.import.file') }}</label><input id="bio" type="file" name="file" accept=".csv,.xlsx" class="field py-1.5" required>
                    @error('file')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror</div>
                <button class="btn-secondary"><i data-lucide="upload" class="size-4"></i>{{ __('attendance.import.submit') }}</button>
            </form>
            @if ($imports->isNotEmpty())
                <h3 class="mt-5 text-sm font-medium">{{ __('attendance.import.history') }}</h3>
                <ul class="mt-2 divide-y divide-line text-xs">
                    @foreach ($imports as $i)
                        <li class="py-2">
                            <span class="font-medium">{{ $i->file_name }}</span> · {{ $i->created_at->diffForHumans() }}{{ $i->user ? ' · '.$i->user->name : '' }}
                            <span class="block text-ink-subtle">{{ __('attendance.import.summary', ['rows' => $i->rows, 'records' => $i->records, 'skipped' => $i->skipped, 'errors' => count($i->errors ?? [])]) }}</span>
                            @if ($i->errors)<details><summary class="cursor-pointer text-danger">…</summary><ul class="mt-1 space-y-0.5 text-danger">@foreach (array_slice($i->errors, 0, 30) as $e)<li>{{ $e }}</li>@endforeach</ul></details>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section aria-labelledby="sites-h" class="space-y-3">
        <div><h2 id="sites-h" class="font-semibold">{{ $p('sites') }}</h2><p class="text-xs text-ink-subtle">{{ $p('sites_help') }}</p></div>
        <div class="grid gap-4 lg:grid-cols-2">
            @forelse ($sites as $s)
                <form method="POST" action="{{ route('tenant.attendance.sites.update', $s->id) }}" class="card space-y-3 p-5" novalidate>@csrf @method('PUT')
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-medium {{ $s->is_active ? '' : 'text-ink-subtle line-through' }}">{{ $s->name }}</p>
                        @if ($s->qr_enabled && $s->is_active)<a href="{{ route('tenant.attendance.kiosk', $s->id) }}" class="btn-secondary px-3 py-1.5 text-xs" target="_blank" rel="noopener"><i data-lucide="qr-code" class="size-4"></i>{{ $p('open_kiosk') }}</a>@endif
                    </div>
                    @include('tenant.attendance.partials.site-fields', ['site' => $s])
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($s->is_active) class="accent-[var(--brand-primary)]"> {{ $fl('is_active') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="rotate_qr" value="1" class="accent-[var(--brand-primary)]"> {{ $fl('rotate_qr') }}</label>
                    <button class="btn-secondary">{{ __('common.save') }}</button>
                </form>
            @empty
                <p class="card p-6 text-sm text-ink-subtle">{{ $p('no_sites') }}</p>
            @endforelse
            <form method="POST" action="{{ route('tenant.attendance.sites.store') }}" class="card space-y-3 p-5" novalidate>@csrf
                <h3 class="font-medium">{{ $p('new_site') }}</h3>
                @include('tenant.attendance.partials.site-fields', ['site' => null])
                <button class="btn-primary">{{ $p('new_site') }}</button>
            </form>
        </div>
    </section>
</x-layouts.tenant>
