<x-layouts.tenant :title="__('leave.my_title')">
    <x-ui.page-header :title="__('leave.my_title')" :subtitle="__('leave.year_range', ['from' => $range[0]->toDateString(), 'to' => $range[1]->toDateString()])" />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($balances as $b)
            <section class="card p-5">
                <div class="flex items-center gap-2"><span class="size-2.5 rounded-full" style="background: {{ $b['type']->color }}"></span><h2 class="text-sm font-medium">{{ $b['type']->name }}</h2></div>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $b['available'] ?? '∞' }}</p>
                <p class="text-xs text-ink-subtle">{{ __('leave.available') }}</p>
                @if ($b['balance'])
                    <p class="mt-2 text-xs text-ink-muted">{{ __('leave.credited') }} {{ $b['balance']->credited() }} · {{ __('leave.used') }} {{ $b['balance']->used }}
                        @if ((float) $b['balance']->carried_forward > 0) · {{ __('leave.carried') }} {{ $b['balance']->carried_forward }}@endif</p>
                @endif
            </section>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <h2 class="px-6 pt-5 font-semibold">{{ __('leave.my_requests') }}</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.type') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.from') }} – {{ __('leave.to') }}</th>
                        <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('leave.days') }}</th>
                        <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('leave.status') }}</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                    </tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($requests as $r)
                            <tr>
                                <td class="px-4 py-3">{{ $r->leaveType->name }}</td>
                                <td class="px-4 py-3">{{ $r->start_date->format('d M') }}{{ $r->start_half ? ' ½' : '' }} – {{ $r->end_date->format('d M Y') }}{{ $r->end_half ? ' ½' : '' }}
                                    @if ($r->decision_note)<p class="text-xs text-ink-subtle">{{ $r->decision_note }}</p>@endif</td>
                                <td class="px-4 py-3 text-end tabular-nums">{{ $r->days }}</td>
                                <td class="px-4 py-3">@include('partials.leave-status', ['status' => $r->status])</td>
                                <td class="px-4 py-3 text-end">
                                    @if ($r->status === 'pending')
                                        <form method="POST" action="{{ route('tenant.leave.cancel', $r) }}">@csrf<button class="text-xs text-danger hover:underline">{{ __('leave.cancel') }}</button></form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-ink-subtle">{{ __('leave.no_requests') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 pb-4">{{ $requests->links() }}</div>
        </section>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('leave.apply') }}</h2>
            <div class="mt-4">@include('partials.leave-form', ['types' => $types])</div>
        </section>
    </div>
</x-layouts.tenant>
