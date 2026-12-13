<x-layouts.platform :title="__('billing.invoice.new_for', ['company' => $tenant->name])">
    <x-ui.page-header :title="__('billing.invoice.new_for', ['company' => $tenant->name])" />
    @php
        $oldItems = old('items', [['type' => 'custom', 'description' => '', 'quantity' => 1, 'unit_price' => '']]);
        $types = collect(\App\Models\InvoiceItem::MANUAL_TYPES)->mapWithKeys(fn ($t) => [$t => __('billing.items.types.'.$t)])->all();
    @endphp
    <form method="POST" action="{{ route('platform.tenants.invoices.store', $tenant) }}" class="space-y-6" novalidate
          x-data="{ items: @js(array_values($oldItems)), add() { this.items.push({ type: 'custom', description: '', quantity: 1, unit_price: '' }) }, remove(i) { if (this.items.length > 1) this.items.splice(i, 1) } }">
        @csrf
        <section class="card grid gap-4 p-6 sm:grid-cols-3">
            <x-ui.input name="currency" maxlength="3" :label="__('billing.invoice.currency')" :value="$tenant->currency" required />
            <div class="space-y-1.5">
                <label for="f-tax" class="label">{{ __('billing.invoice.tax') }}</label>
                <select id="f-tax" name="tax_rate_id" class="field">
                    <option value="auto">{{ __('billing.invoice.tax_auto') }}{{ $defaultTax ? ' — '.$defaultTax->name.' '.$defaultTax->percent().'%' : '' }}</option>
                    <option value="none" @selected(old('tax_rate_id') === 'none')>{{ __('billing.invoice.tax_none') }}</option>
                    @foreach ($taxRates as $t)<option value="{{ $t->id }}" @selected(old('tax_rate_id') == $t->id)>{{ $t->name }} {{ $t->percent() }}%{{ $t->country_code ? ' ('.$t->country_code.')' : '' }}</option>@endforeach
                </select>
            </div>
            <x-ui.input name="due_days" type="number" min="0" max="180" :label="__('billing.invoice.due_days')" :value="config('billing.due_days')" />
            <x-ui.input name="coupon" :label="__('billing.invoice.coupon')" />
        </section>

        <section class="card p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">{{ __('billing.invoice.items') }}</h2>
                <button type="button" class="btn-secondary px-3 py-1.5 text-xs" x-on:click="add()"><i data-lucide="plus" class="size-4"></i>{{ __('billing.invoice.add_item') }}</button>
            </div>
            @error('items')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
            <div class="mt-4 space-y-3">
                <template x-for="(item, i) in items" :key="i">
                    <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-12">
                        <select :name="`items[${i}][type]`" x-model="item.type" class="field sm:col-span-2" aria-label="{{ __('billing.invoice.type') }}">
                            @foreach ($types as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                        <input :name="`items[${i}][description]`" x-model="item.description" class="field sm:col-span-5" placeholder="{{ __('billing.invoice.description') }}" aria-label="{{ __('billing.invoice.description') }}">
                        <input :name="`items[${i}][quantity]`" x-model="item.quantity" type="number" min="1" class="field sm:col-span-1" aria-label="{{ __('billing.invoice.quantity') }}">
                        <input :name="`items[${i}][unit_price]`" x-model="item.unit_price" inputmode="decimal" class="field sm:col-span-3" placeholder="0.00" aria-label="{{ __('billing.invoice.unit_price') }}">
                        <button type="button" class="text-xs text-danger hover:underline sm:col-span-1" x-on:click="remove(i)">{{ __('billing.invoice.remove_item') }}</button>
                    </div>
                </template>
            </div>
            @foreach ($errors->getMessages() as $key => $messages)
                @if (str_starts_with($key, 'items.'))<p class="mt-1 text-sm text-danger">{{ $messages[0] }}</p>@endif
            @endforeach
        </section>

        <section class="card space-y-4 p-6">
            <x-ui.textarea name="notes" :label="__('billing.invoice.notes')" rows="2" />
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="issue" value="1" @checked(old('issue', true)) class="accent-[var(--brand-primary)]"> {{ __('billing.invoice.issue_now') }}</label>
        </section>

        <div class="flex gap-3">
            <button class="btn-primary">{{ __('billing.invoice.save') }}</button>
            <a href="{{ route('platform.tenants.subscription', $tenant) }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.platform>
