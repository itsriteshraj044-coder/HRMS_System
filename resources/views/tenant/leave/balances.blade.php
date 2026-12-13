<x-layouts.tenant :title="__('leave.balances.title')">
    <x-ui.page-header :title="__('leave.balances.title')" :subtitle="__('leave.balances.subtitle')">
        <x-slot:actions>
            <form method="GET" class="flex gap-2">
                <label for="year" class="sr-only">{{ __('leave.balances.year') }}</label>
                <input id="year" name="year" type="number" min="2000" max="2100" value="{{ $year }}" class="field w-24">
                <button class="btn-secondary">{{ __('common.filter') }}</button>
            </form>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.employee') }}</th>
                    @foreach ($types as $type)<th scope="col" class="px-4 py-3 text-end font-medium">{{ $type->name }}</th>@endforeach
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <tr x-data="{ open: false }" class="align-top">
                            <td class="px-4 py-3"><p class="font-medium">{{ $row['employee']->display_name }}</p><p class="text-xs text-ink-subtle">{{ $row['employee']->employee_code }}</p></td>
                            @foreach ($types as $type)
                                @php $cell = $row['cells'][$type->id] ?? null; @endphp
                                <td class="px-4 py-3 text-end tabular-nums">
                                    @if ($cell)<span class="font-medium">{{ $cell['available'] }}</span><span class="block text-xs text-ink-subtle">{{ $cell['balance']->credited() }} / {{ __('leave.used') }} {{ $cell['balance']->used }}</span>@else — @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-3 text-end">
                                <button type="button" class="text-sm font-medium text-brand hover:underline" x-on:click="open = ! open">{{ __('leave.balances.adjust') }}</button>
                                <form x-show="open" x-cloak method="POST" action="{{ route('tenant.leave.adjust') }}" class="mt-2 grid gap-2 text-start" novalidate>@csrf
                                    <input type="hidden" name="employee_id" value="{{ $row['employee']->id }}">
                                    <input type="hidden" name="year" value="{{ $year }}">
                                    <select name="leave_type_id" class="field py-1.5" aria-label="{{ __('leave.type') }}">@foreach ($types as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select>
                                    <input name="delta" placeholder="{{ __('leave.balances.delta') }}" class="field py-1.5" aria-label="{{ __('leave.balances.delta') }}">
                                    <input name="reason" placeholder="{{ __('leave.balances.reason') }}" class="field py-1.5" aria-label="{{ __('leave.balances.reason') }}">
                                    <button class="btn-primary py-1.5 text-xs">{{ __('common.save') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @error('delta')<p class="text-sm text-danger">{{ $message }}</p>@enderror
    {{ $employees->links() }}
</x-layouts.tenant>
