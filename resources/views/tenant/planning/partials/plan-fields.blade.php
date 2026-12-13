@php $sfx = $plan ? '-'.$plan->id : ''; @endphp
<x-ui.input name="role_title" :id="'p-role'.$sfx" :label="__('planning.fields.role_title')" :value="$plan?->role_title" required />
<x-ui.select name="designation_id" :id="'p-des'.$sfx" :label="__('planning.fields.designation')" :options="$designations" :value="$plan?->designation_id" placeholder="—" />
<x-ui.select name="incumbent_employee_id" :id="'p-inc'.$sfx" :label="__('planning.fields.incumbent')" :options="$employees" :value="$plan?->incumbent_employee_id" :placeholder="__('planning.vacant')" />
<div class="grid grid-cols-2 gap-3">
    <x-ui.select name="risk_of_loss" :id="'p-risk'.$sfx" :label="__('planning.fields.risk_of_loss')" :options="__('planning.levels')" :value="$plan?->risk_of_loss ?? 'medium'" />
    <x-ui.select name="impact" :id="'p-imp'.$sfx" :label="__('planning.fields.impact')" :options="__('planning.levels')" :value="$plan?->impact ?? 'high'" />
</div>
<x-ui.textarea name="notes" :id="'p-notes'.$sfx" :label="__('planning.fields.notes')" :value="$plan?->notes" rows="2" />
