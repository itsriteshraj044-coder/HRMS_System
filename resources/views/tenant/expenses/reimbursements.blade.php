<x-layouts.tenant :title="__('expenses.reimbursements.title')">
    <x-ui.page-header :title="__('expenses.reimbursements.title')" :subtitle="__('expenses.reimbursements.subtitle')" />
    <nav class="flex gap-2" aria-label="{{ __('expenses.status') }}">
        @foreach (['pending', 'scheduled', 'paid'] as $s)
            <a href="?status={{ $s }}" class="btn-secondary px-3 py-1.5 text-xs {{ $status === $s ? 'border-brand text-brand' : '' }}" @if ($status === $s) aria-current="page" @endif>{{ __('expenses.reimbursements.statuses.'.$s) }}</a>
        @endforeach
    </nav>
    <div class="space-y-3">
        @forelse ($items as $r)
            <article class="card flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="font-medium">{{ $r->employee->display_name }} · {{ money($r->amount_minor, $r->currency) }}</p>
                    <p class="text-sm text-ink-muted">{{ $r->claim?->title }} @if ($r->method)· {{ __('expenses.reimbursements.methods.'.$r->method) }}@endif @if ($r->paid_at)· {{ $r->paid_at->toDateString() }}@endif</p>
                </div>
                @if ($r->status === 'pending')
                    <form method="POST" action="{{ route('tenant.reimbursements.pay', $r->id) }}" class="flex flex-col gap-2 sm:flex-row">@csrf
                        <label for="m-{{ $r->id }}" class="sr-only">{{ __('expenses.reimbursements.method') }}</label>
                        <select id="m-{{ $r->id }}" name="method" class="field">@foreach (['bank_transfer', 'cash'] as $m)<option value="{{ $m }}">{{ __('expenses.reimbursements.methods.'.$m) }}</option>@endforeach</select>
                        <label for="ref-{{ $r->id }}" class="sr-only">{{ __('expenses.reimbursements.reference') }}</label>
                        <input id="ref-{{ $r->id }}" name="reference" placeholder="{{ __('expenses.reimbursements.reference') }}" class="field">
                        <button class="btn-primary">{{ __('expenses.reimbursements.pay') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('expenses.reimbursements.empty') }}</p>
        @endforelse
    </div>
    {{ $items->links() }}
</x-layouts.tenant>
