@php
    $tz = app(\App\Support\Tenancy\TenantContext::class)->get()->timezone;
    $fmt = fn ($dt) => $dt ? $dt->copy()->setTimezone($tz)->format('H:i') : '';
@endphp
<x-layouts.tenant :title="__('attendance.team_title')">
    <x-ui.page-header :title="__('attendance.team_title')" :subtitle="__('attendance.team_subtitle')">
        <x-slot:actions>
            <a href="{{ route('tenant.attendance.export', ['month' => $date->format('Y-m')]) }}" class="btn-secondary"><i data-lucide="file-down" class="size-4"></i>{{ __('attendance.export') }}</a>
        </x-slot:actions>
    </x-ui.page-header>

    <form method="GET" class="flex flex-col gap-2 sm:flex-row">
        <label for="date" class="sr-only">{{ __('attendance.date') }}</label>
        <input id="date" type="date" name="date" value="{{ $date->toDateString() }}" class="field sm:w-48">
        <label for="department" class="sr-only">{{ __('employees.fields.department_id') }}</label>
        <select id="department" name="department" class="field sm:w-56">
            <option value="">{{ __('attendance.all_departments') }}</option>
            @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(($filters['department'] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select>
        <button class="btn-secondary">{{ __('common.filter') }}</button>
    </form>

    <dl class="grid grid-cols-3 gap-3 sm:grid-cols-6">
        @foreach (['present', 'half_day', 'absent', 'on_leave', 'incomplete', 'holiday'] as $s)
            <div class="card p-3"><dt class="text-xs text-ink-subtle">{{ __('attendance.statuses.'.$s) }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $summary[$s] ?? 0 }}</dd></div>
        @endforeach
    </dl>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('common.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.in') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.out') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('attendance.late') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('attendance.status') }}</th>
                    @if ($canManage)<th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>@endif
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($employees as $e)
                        @php $r = $records->get($e->id); @endphp
                        <tr x-data="{ open: false }">
                            <td class="px-4 py-2"><p class="font-medium">{{ $e->display_name }}</p><p class="text-xs text-ink-subtle">{{ $e->department?->name }}</p></td>
                            <td class="px-4 py-2 tabular-nums">{{ $fmt($r?->check_in_at) ?: '—' }}</td>
                            <td class="px-4 py-2 tabular-nums">{{ $fmt($r?->check_out_at) ?: '—' }}</td>
                            <td class="hidden px-4 py-2 md:table-cell">{{ $r?->late_minutes ? __('attendance.minutes', ['count' => $r->late_minutes]) : '—' }}</td>
                            <td class="px-4 py-2">@include('partials.attendance-status', ['status' => $r?->status])
                                @if ($r && $r->source !== 'web')<span class="ms-1 text-xs text-ink-subtle">{{ __('attendance.sources.'.$r->source) }}</span>@endif</td>
                            @if ($canManage)
                                <td class="px-4 py-2 text-end">
                                    <button type="button" class="text-sm font-medium text-brand hover:underline" x-on:click="open = ! open">{{ __('attendance.manual') }}</button>
                                    <form x-show="open" x-cloak method="POST" action="{{ route('tenant.attendance.manual', $e) }}" class="mt-2 grid gap-2 text-start sm:grid-cols-5">@csrf
                                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                                        <input type="time" name="check_in" value="{{ $fmt($r?->check_in_at) }}" class="field py-1.5" aria-label="{{ __('attendance.in') }}">
                                        <input type="time" name="check_out" value="{{ $fmt($r?->check_out_at) }}" class="field py-1.5" aria-label="{{ __('attendance.out') }}">
                                        <select name="status" class="field py-1.5" aria-label="{{ __('attendance.status') }}">
                                            <option value="">—</option>
                                            @foreach (['present', 'half_day', 'absent', 'on_leave', 'holiday', 'weekly_off'] as $s)<option value="{{ $s }}" @selected($r?->status === $s)>{{ __('attendance.statuses.'.$s) }}</option>@endforeach
                                        </select>
                                        <input name="notes" value="{{ $r?->notes }}" placeholder="{{ __('attendance.notes') }}" class="field py-1.5" aria-label="{{ __('attendance.notes') }}">
                                        <button class="btn-primary py-1.5 text-xs">{{ __('common.save') }}</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-ink-subtle">{{ __('attendance.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $employees->links() }}
</x-layouts.tenant>
