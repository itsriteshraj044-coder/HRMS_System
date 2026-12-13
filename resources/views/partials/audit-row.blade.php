{{-- $log (AuditLog), $actorLabel (string), $workspace (?string) --}}
<tr class="align-top">
    <td class="whitespace-nowrap px-4 py-3 text-ink-muted">
        <time datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->toDayDateTimeString() }} UTC">{{ $log->created_at->diffForHumans() }}</time>
    </td>
    @isset($workspace)
        <td class="px-4 py-3">{{ $workspace ?? '—' }}</td>
    @endisset
    <td class="px-4 py-3">{{ $actorLabel }}</td>
    <td class="px-4 py-3"><code class="text-xs">{{ $log->event }}</code></td>
    <td class="px-4 py-3">
        @if ($log->old_values || $log->new_values || $log->metadata)
            <details class="group">
                <summary class="cursor-pointer text-xs font-medium text-brand">{{ __('audit.show_details') }}</summary>
                <pre class="mt-2 max-w-md overflow-x-auto rounded-lg bg-surface-sunken p-3 text-xs">{{ json_encode(array_filter(['old' => $log->old_values, 'new' => $log->new_values, 'meta' => $log->metadata]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </details>
        @else
            <span class="text-ink-subtle">—</span>
        @endif
    </td>
    <td class="hidden whitespace-nowrap px-4 py-3 text-xs text-ink-subtle lg:table-cell">{{ $log->ip_address }}</td>
</tr>
