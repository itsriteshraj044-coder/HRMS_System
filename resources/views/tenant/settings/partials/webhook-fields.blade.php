@php $events = (array) ($hook?->events ?? []); @endphp
<x-ui.input name="name" :label="__('integrations.webhooks.name')" :value="$hook?->name" required />
<x-ui.input name="url" type="url" :label="__('integrations.webhooks.url')" :value="$hook?->url" placeholder="https://" required />
<fieldset>
    <legend class="label">{{ __('integrations.webhooks.events') }}</legend>
    <div class="grid gap-1 sm:grid-cols-2">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="events[]" value="*" @checked(in_array('*', $events, true)) class="accent-[var(--brand-primary)]"> {{ __('integrations.webhooks.all_events') }}</label>
        @foreach (\App\Services\Integrations\WebhookService::EVENTS as $e)
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="events[]" value="{{ $e }}" @checked(in_array($e, $events, true)) class="accent-[var(--brand-primary)]"> <code class="text-xs">{{ $e }}</code></label>
        @endforeach
    </div>
    @error('events')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
</fieldset>
