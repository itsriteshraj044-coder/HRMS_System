@php $editing = $course->exists; @endphp
<x-layouts.tenant :title="$editing ? __('learning.edit') : __('learning.new')">
    <x-ui.page-header :title="$editing ? __('learning.edit') : __('learning.new')" />
    <form method="POST" action="{{ $editing ? route('tenant.learning.courses.update', $course) : route('tenant.learning.courses.store') }}" class="card grid gap-4 p-6 sm:grid-cols-2" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="sm:col-span-2"><x-ui.input name="title" :label="__('learning.fields.title')" :value="old('title', $course->title)" required /></div>
        <x-ui.input name="category" :label="__('learning.fields.category')" :value="old('category', $course->category)" />
        <x-ui.select name="status" :label="__('learning.fields.status')" :options="__('learning.course_statuses')" :value="old('status', $course->status ?? 'draft')" />
        <x-ui.input name="duration_minutes" type="number" min="1" :label="__('learning.fields.duration_minutes')" :value="old('duration_minutes', $course->duration_minutes)" />
        <x-ui.input name="validity_months" type="number" min="1" max="120" :label="__('learning.fields.validity_months')" :value="old('validity_months', $course->validity_months)" />
        <div class="sm:col-span-2"><x-ui.textarea name="description" :label="__('learning.fields.description')" :value="old('description', $course->description)" rows="2" /></div>
        <div class="sm:col-span-2"><x-ui.input name="content_url" type="url" :label="__('learning.fields.content_url')" :value="old('content_url', $course->content_url)" /></div>
        <div class="sm:col-span-2"><x-ui.textarea name="content" :label="__('learning.fields.content')" :value="old('content', $course->content)" rows="12" /></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_mandatory" value="1" @checked(old('is_mandatory', $course->is_mandatory)) class="accent-[var(--brand-primary)]"> {{ __('learning.fields.is_mandatory') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="self_enroll" value="1" @checked(old('self_enroll', $course->self_enroll)) class="accent-[var(--brand-primary)]"> {{ __('learning.fields.self_enroll') }}</label>
        <div class="flex gap-2 sm:col-span-2">
            <button class="btn-primary">{{ __('common.save') }}</button>
            <a href="{{ $editing ? route('tenant.learning.courses.manage', $course) : route('tenant.learning.courses') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
        </div>
    </form>
</x-layouts.tenant>
