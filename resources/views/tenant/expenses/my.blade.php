<x-layouts.tenant :title="__('expenses.my_title')">
    <x-ui.page-header :title="__('expenses.my_title')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($claims as $c)
                <article class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-medium">{{ $c->title }}</p>
                        <span class="flex items-center gap-2"><span class="font-semibold tabular-nums">{{ money($c->total_minor, $c->currency) }}</span>
                            @include('partials.claim-status', ['status' => $c->status, 'label' => __('expenses.statuses.'.$c->status)])</span>
                    </div>
                    <ul class="mt-2 space-y-1 text-sm text-ink-muted">
                        @foreach ($c->items as $i)
                            <li>{{ $i->spent_on->toDateString() }} · {{ $i->category?->name }} · {{ $i->description }} — {{ money($i->amount_minor, $c->currency) }}
                                @if ($i->receipt_path)<a href="{{ route('tenant.expenses.receipt', $i->id) }}" class="text-brand hover:underline" target="_blank" rel="noopener">{{ __('expenses.view_receipt') }}</a>@endif</li>
                        @endforeach
                    </ul>
                    @if ($c->decision_note)<p class="mt-2 text-xs text-ink-subtle">{{ $c->decision_note }}</p>@endif
                    <div class="mt-3 flex gap-3">
                        @if ($c->status === 'draft')<form method="POST" action="{{ route('tenant.expenses.submit', $c) }}">@csrf<button class="text-sm font-medium text-brand hover:underline">{{ __('expenses.submit') }}</button></form>@endif
                        @if (in_array($c->status, ['draft', 'submitted'], true))<form method="POST" action="{{ route('tenant.expenses.cancel', $c) }}">@csrf<button class="text-sm text-danger hover:underline">{{ __('expenses.cancel') }}</button></form>@endif
                    </div>
                </article>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('expenses.empty') }}</p>
            @endforelse
            {{ $claims->links() }}
        </div>

        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('expenses.new') }}</h2>
            @if ($categories->isEmpty())
                <p class="mt-3 text-sm text-ink-subtle">{{ __('expenses.no_categories') }}</p>
            @else
                <form method="POST" action="{{ route('tenant.expenses.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate
                      x-data="{ rows: [0], next: 1, add() { this.rows.push(this.next++) }, remove(i) { if (this.rows.length > 1) this.rows = this.rows.filter(r => r !== i) } }">@csrf
                    <x-ui.input name="title" :label="__('expenses.title_field')" required />
                    <x-ui.input name="currency" maxlength="3" :label="__('expenses.currency')" :value="$currency" required />
                    <template x-for="i in rows" :key="i">
                        <fieldset class="space-y-2 rounded-lg border border-line p-3">
                            <legend class="px-1 text-xs text-ink-subtle">{{ __('expenses.items') }}</legend>
                            <select :name="`items[${i}][expense_category_id]`" class="field" aria-label="{{ __('expenses.category') }}">
                                @foreach ($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}{{ $cat->requires_receipt ? ' *' : '' }}</option>@endforeach
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="date" :name="`items[${i}][spent_on]`" max="{{ now()->toDateString() }}" class="field" aria-label="{{ __('expenses.date') }}">
                                <input :name="`items[${i}][amount]`" inputmode="decimal" placeholder="0.00" class="field" aria-label="{{ __('expenses.amount') }}">
                            </div>
                            <input :name="`items[${i}][description]`" placeholder="{{ __('expenses.description') }}" class="field" aria-label="{{ __('expenses.description') }}">
                            <input type="file" :name="`items[${i}][receipt]`" accept="image/png,image/jpeg,image/webp,application/pdf" class="field py-1.5" aria-label="{{ __('expenses.receipt') }}">
                            <button type="button" class="text-xs text-danger hover:underline" x-on:click="remove(i)">{{ __('expenses.remove_item') }}</button>
                        </fieldset>
                    </template>
                    <button type="button" class="btn-secondary w-full" x-on:click="add()"><i data-lucide="plus" class="size-4"></i>{{ __('expenses.add_item') }}</button>
                    @foreach ($errors->getMessages() as $key => $messages)
                        @if (str_starts_with($key, 'items'))<p class="text-sm text-danger">{{ $messages[0] }}</p>@endif
                    @endforeach
                    <div class="flex gap-2">
                        <button name="submit" value="1" class="btn-primary flex-1">{{ __('expenses.save_submit') }}</button>
                        <button name="submit" value="0" class="btn-secondary">{{ __('expenses.save_draft') }}</button>
                    </div>
                </form>
            @endif
        </section>
    </div>
</x-layouts.tenant>
