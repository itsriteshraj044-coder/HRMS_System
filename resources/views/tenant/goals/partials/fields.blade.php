@php
    $num = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $sfx = $goal ? '-'.$goal->id : '';
@endphp
<div class="sm:col-span-2"><x-ui.input name="title" :id="'g-title'.$sfx" :label="__('goals.goal_title')" :value="$goal?->title" required /></div>
<div class="sm:col-span-2"><x-ui.textarea name="description" :id="'g-desc'.$sfx" :label="__('goals.description')" :value="$goal?->description" rows="2" /></div>
<div class="sm:col-span-2"><x-ui.input name="metric" :id="'g-metric'.$sfx" :label="__('goals.metric')" :value="$goal?->metric" /></div>
<x-ui.input name="start_value" :id="'g-start'.$sfx" inputmode="decimal" :label="__('goals.start_value')" :value="$num($goal?->start_value ?? 0)" required />
<x-ui.input name="target_value" :id="'g-target'.$sfx" inputmode="decimal" :label="__('goals.target_value')" :value="$num($goal?->target_value ?? 100)" required />
<x-ui.input name="weight" :id="'g-weight'.$sfx" type="number" min="0" max="100" :label="__('goals.weight')" :value="$goal?->weight ?? 0" required />
<x-ui.input name="due_on" :id="'g-due'.$sfx" type="date" :label="__('goals.due_on')" :value="$goal?->due_on?->toDateString()" />
@if ($cycles)
    <x-ui.select name="review_cycle_id" :id="'g-cycle'.$sfx" :label="__('goals.cycle')" :options="$cycles" :value="$goal?->review_cycle_id" placeholder="—" />
@endif
@if ($parents)
    <x-ui.select name="parent_goal_id" :id="'g-parent'.$sfx" :label="__('goals.parent')" :options="$parents" :value="$goal?->parent_goal_id" placeholder="—" />
@endif
