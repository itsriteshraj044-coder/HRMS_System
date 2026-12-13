@php $size = $size ?? 'size-9'; @endphp
@if ($employee->photo_path)
    <img src="{{ route('tenant.employees.photo', $employee) }}" alt="" class="{{ $size }} shrink-0 rounded-full object-cover" loading="lazy">
@else
    <span class="{{ $size }} inline-flex shrink-0 items-center justify-center rounded-full bg-brand/10 text-xs font-semibold text-brand" aria-hidden="true">{{ $employee->initials() }}</span>
@endif
