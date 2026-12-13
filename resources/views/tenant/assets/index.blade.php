<x-layouts.tenant :title="__('assets.title')">
    <x-ui.page-header :title="__('assets.title')" />

    @if ($mine->isNotEmpty())
        <section class="card p-6" aria-labelledby="mine-h">
            <h2 id="mine-h" class="font-semibold">{{ __('assets.my_assets') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($mine as $a)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                        <span><span class="font-medium">{{ $a->asset->name }}</span> <span class="text-ink-subtle">· {{ $a->asset->tag }}{{ $a->asset->serial_number ? ' · '.$a->asset->serial_number : '' }} · {{ __('assets.assigned_on') }} {{ $a->assigned_on->toFormattedDateString() }}</span></span>
                        @if ($a->acknowledged)
                            <span class="badge bg-success/10 text-success">{{ __('assets.confirmed') }}</span>
                        @else
                            <form method="POST" action="{{ route('tenant.assets.acknowledge', $a->id) }}">@csrf<button class="btn-secondary px-3 py-1.5 text-xs">{{ __('assets.confirm_receipt') }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid gap-6 {{ $manage ? 'lg:grid-cols-3' : '' }}">
        <div class="space-y-3 {{ $manage ? 'lg:col-span-2' : '' }}">
            @if ($manage)
                <div class="flex flex-wrap items-center gap-2">
                    <a href="?" class="btn-secondary px-3 py-1.5 text-xs {{ $status === null ? 'border-brand text-brand' : '' }}">{{ __('recruitment.all') }}</a>
                    @foreach (\App\Models\Asset::STATUSES as $s)
                        <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}">{{ __('assets.statuses.'.$s) }} ({{ $counts[$s] ?? 0 }})</a>
                    @endforeach
                    <form method="GET" class="ms-auto flex gap-2" role="search">
                        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                        <label for="q" class="sr-only">{{ __('assets.search') }}</label>
                        <input id="q" name="q" value="{{ $q }}" placeholder="{{ __('assets.search') }}" class="field py-1.5">
                    </form>
                </div>
            @endif
            <div class="card overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr>
                        <th class="px-4 py-3 text-start">{{ __('assets.fields.tag') }}</th><th class="px-4 py-3 text-start">{{ __('assets.fields.name') }}</th>
                        <th class="px-4 py-3 text-start">{{ __('assets.holder') }}</th><th class="px-4 py-3 text-start">{{ __('assets.fields.status') }}</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($assets as $a)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs"><a href="{{ route('tenant.assets.show', $a) }}" class="text-brand hover:underline">{{ $a->tag }}</a></td>
                                <td class="px-4 py-3">{{ $a->name }}<p class="text-xs text-ink-subtle">{{ collect([$a->category, $a->brand, $a->model])->filter()->implode(' · ') }}</p></td>
                                <td class="px-4 py-3">{{ $a->currentAssignment?->employee?->display_name ?? '—' }}</td>
                                <td class="px-4 py-3">@include('partials.claim-status', ['status' => match ($a->status) { 'available' => 'approved', 'assigned' => 'pending', 'lost' => 'rejected', default => 'other' }, 'label' => __('assets.statuses.'.$a->status)])</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-ink-subtle">{{ __('assets.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $assets->links() }}
        </div>

        @if ($manage)
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('assets.new') }}</h2>
                <form method="POST" action="{{ route('tenant.assets.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                    @include('tenant.assets.partials.fields', ['asset' => null])
                    <button class="btn-primary w-full">{{ __('assets.new') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.tenant>
