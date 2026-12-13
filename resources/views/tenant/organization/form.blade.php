@php $label = __('organization.singular.'.$type); $editing = $record->exists; @endphp
<x-layouts.tenant :title="$editing ? __('organization.edit', ['type' => $label]) : __('organization.new', ['type' => $label])">
    <x-ui.page-header :title="$editing ? __('organization.edit', ['type' => $label]).': '.$record->name : __('organization.new', ['type' => $label])" />

    <form method="POST" action="{{ $editing ? route('tenant.organization.update', [$type, $record->id]) : route('tenant.organization.store', $type) }}" class="card grid max-w-3xl gap-4 p-6 sm:grid-cols-2" novalidate>
        @csrf @if ($editing) @method('PUT') @endif
        @foreach ($fields as $name => $spec)
            @php [$kind, $options] = [$spec[0], $spec[1] ?? []]; $flabel = __('organization.fields.'.$name); @endphp
            @switch($kind)
                @case('select')
                    <x-ui.select :name="$name" :label="$flabel" :options="collect($options)->except($editing && $type === 'departments' && $name === 'parent_id' ? [$record->id] : [])->all()" :value="$record->{$name}" :placeholder="'—'" />
                    @break
                @case('textarea')
                    <x-ui.textarea :name="$name" :label="$flabel" :value="$record->{$name}" class="sm:col-span-2" rows="2" />
                    @break
                @case('checkbox')
                    <div class="flex items-center gap-2 pt-6">
                        <input type="hidden" name="{{ $name }}" value="0">
                        <input id="f-{{ $name }}" type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $record->{$name} ?? ($name === 'is_active'))) class="accent-[var(--brand-primary)]">
                        <label for="f-{{ $name }}" class="text-sm">{{ $flabel }}</label>
                    </div>
                    @break
                @case('money')
                    @php $minor = $record->{$name.'_minor'} ?? null; @endphp
                    <x-ui.input :name="$name" inputmode="decimal" :label="$flabel" :value="$minor !== null && $record->currency ? money_input($minor, $record->currency) : null" />
                    @break
                @default
                    <x-ui.input :name="$name" :type="$kind" :label="$flabel" :value="$record->{$name}" :required="in_array($name, ['name', 'code'], true)" />
            @endswitch
        @endforeach
        <div class="flex gap-3 sm:col-span-2">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ route('tenant.organization.index', $type) }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
