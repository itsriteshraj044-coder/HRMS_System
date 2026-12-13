{{-- Shared leave application form. $types: collection of LeaveType; optional $employees for HR on-behalf. --}}
<form method="POST" action="{{ route('tenant.leave.apply') }}" class="space-y-3" novalidate x-data="{ single: true }">@csrf
    @if (! empty($employees) && $employees->isNotEmpty())
        <x-ui.select name="employee_id" :label="__('leave.apply_for')" :options="$employees->all()" :placeholder="__('leave.myself')" />
    @endif
    <x-ui.select name="leave_type_id" :label="__('leave.type')" :options="$types->pluck('name', 'id')->all()" required />
    <div class="grid grid-cols-2 gap-3">
        <x-ui.input name="start_date" type="date" :label="__('leave.from')" required />
        <x-ui.input name="end_date" type="date" :label="__('leave.to')" required />
    </div>
    <div class="flex flex-wrap gap-4">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="start_half" value="1" @checked(old('start_half')) class="accent-[var(--brand-primary)]"> {{ __('leave.start_half') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="end_half" value="1" @checked(old('end_half')) class="accent-[var(--brand-primary)]"> {{ __('leave.end_half') }}</label>
    </div>
    @error('start_half')<p class="text-sm text-danger">{{ $message }}</p>@enderror
    <x-ui.textarea name="reason" :label="__('leave.reason')" rows="2" />
    <button class="btn-primary w-full">{{ __('leave.submit') }}</button>
</form>
