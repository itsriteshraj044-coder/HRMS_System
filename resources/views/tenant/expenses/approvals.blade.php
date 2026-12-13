<x-layouts.tenant :title="__('expenses.approvals_title')">
    <x-ui.page-header :title="__('expenses.approvals_title')" />
    <div class="space-y-3">
        @forelse ($claims as $c)
            <article class="card flex flex-col gap-4 p-5 lg:flex-row lg:items-start lg:justify-between">
                <div class="flex gap-3">
                    @include('partials.employee-avatar', ['employee' => $c->employee])
                    <div>
                        <p class="font-medium">{{ $c->employee->display_name }} — {{ $c->title }} <span class="font-semibold">{{ money($c->total_minor, $c->currency) }}</span></p>
                        <ul class="mt-1 space-y-0.5 text-sm text-ink-muted">
                            @foreach ($c->items as $i)
                                <li>{{ $i->spent_on->toDateString() }} · {{ $i->category?->name }} · {{ $i->description }} — {{ money($i->amount_minor, $c->currency) }}
                                    @if ($i->receipt_path)<a href="{{ route('tenant.expenses.receipt', $i->id) }}" class="text-brand hover:underline" target="_blank" rel="noopener">{{ __('expenses.view_receipt') }}</a>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                @if (isset($inWorkflow[$c->id]))
                    <a href="{{ route('tenant.workflows.show', $inWorkflow[$c->id]) }}" class="btn-secondary">{{ __('workflows.open_in_inbox') }}</a>
                @else
                    <form method="POST" action="{{ route('tenant.expenses.decide', $c) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">@csrf
                        <label for="note-{{ $c->id }}" class="sr-only">{{ __('expenses.note') }}</label>
                        <input id="note-{{ $c->id }}" name="note" placeholder="{{ __('expenses.note') }}" class="field sm:w-56">
                        <button name="decision" value="approve" class="btn-primary">{{ __('expenses.approve') }}</button>
                        <button name="decision" value="reject" class="btn-secondary">{{ __('expenses.reject') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('expenses.no_pending') }}</p>
        @endforelse
    </div>
    {{ $claims->links() }}
</x-layouts.tenant>
