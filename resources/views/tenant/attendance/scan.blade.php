<x-layouts.tenant :title="__('attendance.policy.scan_title')">
    <x-ui.page-header :title="__('attendance.policy.scan_title')" :subtitle="__('attendance.policy.scan_help', ['site' => $site->name])" />
    <form method="POST" action="{{ route('tenant.attendance.qr.punch') }}" class="card max-w-md space-y-3 p-6">@csrf
        <input type="hidden" name="site" value="{{ $site->id }}"><input type="hidden" name="code" value="{{ $code }}">
        <p class="text-sm">{{ $me->display_name }}</p>
        @error('action')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        <button class="btn-primary w-full py-3 text-base"><i data-lucide="scan-line" class="size-5"></i>{{ __('attendance.policy.scan_confirm') }}</button>
    </form>
</x-layouts.tenant>
