@php $fl = fn ($k) => __('attendance.policy.fields.'.$k); $sfx = $site ? '-'.$site->id : ''; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-ui.input name="name" :id="'s-name'.$sfx" :label="$fl('name')" :value="$site?->name" required />
    <x-ui.select name="branch_id" :id="'s-branch'.$sfx" :label="$fl('branch')" :options="$branches" :value="$site?->branch_id" placeholder="—" />
    <x-ui.input name="latitude" :id="'s-lat'.$sfx" inputmode="decimal" :label="$fl('latitude')" :value="$site?->latitude" />
    <x-ui.input name="longitude" :id="'s-lng'.$sfx" inputmode="decimal" :label="$fl('longitude')" :value="$site?->longitude" />
    <x-ui.input name="radius_m" :id="'s-rad'.$sfx" type="number" min="20" :label="$fl('radius_m')" :value="$site?->radius_m" />
</div>
<x-ui.textarea name="ip_ranges" :id="'s-ip'.$sfx" :label="$fl('ip_ranges')" :value="implode(\"\n\", $site?->ip_ranges ?? [])" rows="2" />
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="qr_enabled" value="1" @checked($site?->qr_enabled) class="accent-[var(--brand-primary)]"> {{ $fl('qr_enabled') }}</label>
