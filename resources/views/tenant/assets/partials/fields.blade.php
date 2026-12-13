@php $cur = $asset?->currency ?? $currency ?? null; @endphp
<div class="grid grid-cols-2 gap-3">
    <x-ui.input name="tag" :label="__('assets.fields.tag')" :value="$asset?->tag" required />
    <x-ui.input name="category" :label="__('assets.fields.category')" :value="$asset?->category" />
</div>
<x-ui.input name="name" :label="__('assets.fields.name')" :value="$asset?->name" required />
<div class="grid grid-cols-2 gap-3">
    <x-ui.input name="brand" :label="__('assets.fields.brand')" :value="$asset?->brand" />
    <x-ui.input name="model" :label="__('assets.fields.model')" :value="$asset?->model" />
</div>
<x-ui.input name="serial_number" :label="__('assets.fields.serial_number')" :value="$asset?->serial_number" />
<div class="grid grid-cols-2 gap-3">
    <x-ui.input name="purchased_on" type="date" :label="__('assets.fields.purchased_on')" :value="$asset?->purchased_on?->toDateString()" />
    <x-ui.input name="warranty_until" type="date" :label="__('assets.fields.warranty_until')" :value="$asset?->warranty_until?->toDateString()" />
    <x-ui.input name="currency" maxlength="3" :label="__('assets.fields.currency')" :value="$cur" />
    <x-ui.input name="cost" inputmode="decimal" :label="__('assets.fields.cost')" :value="$asset && $asset->cost_minor !== null ? money_input($asset->cost_minor, $asset->currency) : null" />
</div>
<x-ui.select name="branch_id" :label="__('assets.fields.branch')" :options="$branches" :value="$asset?->branch_id" placeholder="—" />
<div class="grid grid-cols-2 gap-3">
    <x-ui.select name="condition" :label="__('assets.fields.condition')" :options="__('assets.conditions')" :value="$asset?->condition ?? 'good'" />
    @if ($asset)
        <x-ui.select name="status" :label="__('assets.fields.status')" :options="collect(__('assets.statuses'))->when($asset->status !== 'assigned', fn ($c) => $c->except('assigned'))->all()" :value="$asset->status" />
    @endif
</div>
<x-ui.textarea name="notes" :label="__('assets.fields.notes')" :value="$asset?->notes" rows="2" />
