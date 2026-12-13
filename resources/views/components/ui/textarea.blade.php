@props(['name', 'label', 'value' => null, 'hint' => null, 'rows' => 3, 'required' => false])
@php
    $id = $attributes->get('id', 'f-'.str_replace(['[', ']', '.'], '-', $name));
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink">{{ $label }}</label>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" @required($required)
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif ($hint) aria-describedby="{{ $id }}-hint" @endif
        {{ $attributes->except(['class', 'id'])->merge(['class' => 'field'.($hasError ? ' field-error' : '')]) }}>{{ old($errorKey, $value) }}</textarea>
    @if ($hasError)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $errors->first($errorKey) }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-hint" class="text-xs text-ink-subtle">{{ $hint }}</p>
    @endif
</div>
