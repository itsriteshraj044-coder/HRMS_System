<x-ui.input name="title" :label="__('compliance.fields.title')" :value="$item?->title" required />
<x-ui.select name="category" :label="__('compliance.fields.category')" :options="__('compliance.categories')" :value="$item?->category ?? 'statutory_filing'" />
<x-ui.textarea name="description" :label="__('compliance.fields.description')" :value="$item?->description" rows="2" />
<div class="grid grid-cols-2 gap-3">
    <x-ui.select name="frequency" :label="__('compliance.fields.frequency')" :options="__('compliance.frequencies')" :value="$item?->frequency ?? 'yearly'" />
    <x-ui.input name="due_on" type="date" :label="__('compliance.fields.due_on')" :value="$item?->due_on?->toDateString()" required />
</div>
<x-ui.input name="remind_days_before" type="number" min="0" max="90" :label="__('compliance.fields.remind_days_before')" :value="$item?->remind_days_before ?? 7" required />
<x-ui.select name="owner_user_id" :label="__('compliance.fields.owner')" :options="$owners" :value="$item?->owner_user_id" placeholder="—" />
