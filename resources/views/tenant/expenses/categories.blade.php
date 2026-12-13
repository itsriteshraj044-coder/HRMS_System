<x-layouts.tenant :title="__('expenses.categories.title')">
    <x-ui.page-header :title="__('expenses.categories.title')" />
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('expenses.categories.name') }}</th>
                    <th scope="col" class="px-4 py-3 text-end font-medium">{{ __('expenses.categories.max_amount') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('expenses.categories.requires_receipt') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @foreach ($categories as $cat)
                        <tr class="{{ $cat->is_active ? '' : 'opacity-60' }}">
                            <td class="px-4 py-3">{{ $cat->name }} <span class="text-xs text-ink-subtle">{{ $cat->code }}</span></td>
                            <td class="px-4 py-3 text-end">{{ $cat->max_amount_minor !== null ? money($cat->max_amount_minor, $currency) : '—' }}</td>
                            <td class="px-4 py-3">{{ $cat->requires_receipt ? __('common.yes') : __('common.no') }}</td>
                            <td class="px-4 py-3 text-end"><form method="POST" action="{{ route('tenant.expenses.categories.toggle', $cat->id) }}">@csrf<button class="text-sm text-brand hover:underline">{{ $cat->is_active ? __('common.deactivate') : __('common.activate') }}</button></form></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('expenses.categories.add') }}</h2>
            <form method="POST" action="{{ route('tenant.expenses.categories.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('expenses.categories.name')" required />
                <x-ui.input name="code" :label="__('expenses.categories.code')" required />
                <x-ui.input name="max_amount" inputmode="decimal" :label="__('expenses.categories.max_amount').' ('.$currency.')'" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="requires_receipt" value="1" class="accent-[var(--brand-primary)]"> {{ __('expenses.categories.requires_receipt') }}</label>
                <button class="btn-primary w-full">{{ __('common.add') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
