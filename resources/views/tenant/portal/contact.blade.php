@php $contacts = old('emergency_contacts', $me->emergency_contacts ?? []); $f = fn ($k) => __('employees.fields.'.$k); @endphp
<x-layouts.tenant :title="__('portal.contact_title')">
    <x-ui.page-header :title="__('portal.contact_title')" :subtitle="__('portal.contact_help')" />
    <form method="POST" action="{{ route('tenant.ess.contact.update') }}" class="card max-w-3xl space-y-4 p-6" novalidate>@csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input name="phone" type="tel" :label="$f('phone')" :value="old('phone', $me->phone)" />
            <x-ui.input name="personal_email" type="email" :label="$f('personal_email')" :value="old('personal_email', $me->personal_email)" />
        </div>
        <x-ui.textarea name="current_address" :label="$f('current_address')" :value="old('current_address', $me->current_address)" rows="3" />
        <fieldset>
            <legend class="font-medium">{{ __('portal.emergency') }}</legend>
            @for ($i = 0; $i < 3; $i++)
                <div class="mt-2 grid gap-3 sm:grid-cols-3">
                    <x-ui.input :name="'emergency_contacts['.$i.'][name]'" :label="$f('contact_name')" :value="$contacts[$i]['name'] ?? null" />
                    <x-ui.input :name="'emergency_contacts['.$i.'][relation]'" :label="$f('contact_relation')" :value="$contacts[$i]['relation'] ?? null" />
                    <x-ui.input :name="'emergency_contacts['.$i.'][phone]'" type="tel" :label="$f('contact_phone')" :value="$contacts[$i]['phone'] ?? null" />
                </div>
            @endfor
        </fieldset>
        <div class="flex gap-2"><button class="btn-primary">{{ __('common.save') }}</button><a href="{{ route('tenant.ess') }}" class="btn-secondary">{{ __('common.cancel') }}</a></div>
    </form>
</x-layouts.tenant>
