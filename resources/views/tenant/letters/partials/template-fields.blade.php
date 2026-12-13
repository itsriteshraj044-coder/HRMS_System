@php $sfx = $t ? '-'.$t->id : ''; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-ui.input name="name" :id="'t-name'.$sfx" :label="__('letters.fields.name')" :value="$t?->name" required />
    <x-ui.select name="category" :id="'t-cat'.$sfx" :label="__('letters.fields.category')" :options="__('letters.categories')" :value="$t?->category ?? 'custom'" />
</div>
<x-ui.textarea name="body" :id="'t-body'.$sfx" :label="__('letters.fields.body')" :value="$t?->body" rows="12" required />
<x-ui.select name="workflow_id" :id="'t-wf'.$sfx" :label="__('letters.fields.workflow')" :options="$workflows" :value="$t?->workflow_id" :placeholder="__('letters.no_workflow')" />
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_requestable" value="1" @checked($t?->is_requestable) class="accent-[var(--brand-primary)]"> {{ __('letters.fields.is_requestable') }}</label>
