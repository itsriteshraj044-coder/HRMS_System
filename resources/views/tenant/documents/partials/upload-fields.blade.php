<x-ui.input name="title" :label="__('documents.fields.title')" required />
<x-ui.select name="category" :label="__('documents.fields.category')" :options="__('documents.categories')" :value="$forEmployee ? 'contract' : 'policy'" />
<x-ui.textarea name="description" :label="__('documents.fields.description')" rows="2" />
<x-ui.input name="expires_on" type="date" :label="__('documents.fields.expires_on')" />
<div>
    <label for="f-file" class="label">{{ __('documents.fields.file') }} <span class="text-danger">*</span></label>
    <input id="f-file" type="file" name="file" class="field py-1.5" required>
    @error('file')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
</div>
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="requires_acknowledgement" value="1" class="accent-[var(--brand-primary)]"> {{ __('documents.fields.requires_acknowledgement') }}</label>
@if ($forEmployee)
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="visible_to_employee" value="1" checked class="accent-[var(--brand-primary)]"> {{ __('documents.fields.visible_to_employee') }}</label>
@endif
