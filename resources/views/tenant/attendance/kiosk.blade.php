<x-layouts.base :title="__('attendance.policy.kiosk_title')">
    <x-slot:head><meta http-equiv="refresh" content="{{ $refresh }}"></x-slot:head>
    <main class="grid min-h-full place-items-center bg-surface p-6 text-center">
        <div>
            <p class="text-sm font-medium text-ink-muted">{{ $site->name }}</p>
            <h1 class="mt-1 text-3xl font-semibold tracking-tight">{{ __('attendance.policy.kiosk_title') }}</h1>
            <div class="mx-auto mt-6 w-fit rounded-2xl bg-white p-4 shadow-[var(--shadow-card)]" role="img" aria-label="{{ __('attendance.policy.kiosk_title') }}">{!! $svg !!}</div>
            <p class="mt-4 max-w-md text-sm text-ink-muted">{{ __('attendance.policy.kiosk_help', ['seconds' => \App\Services\Time\AttendancePolicy::QR_WINDOW]) }}</p>
            <p class="mt-2 font-mono text-2xl tabular-nums">{{ now(app(\App\Support\Tenancy\TenantContext::class)->get()->timezone)->format('H:i') }}</p>
        </div>
    </main>
</x-layouts.base>
