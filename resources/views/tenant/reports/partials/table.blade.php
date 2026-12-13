@if (! empty($result['summary']))
    <div class="flex flex-wrap gap-4">
        @foreach ($result['summary'] as $label => $value)
            <div class="card px-4 py-3"><p class="text-xs text-ink-muted">{{ $label }}</p><p class="text-lg font-semibold tabular-nums">{{ $value }}</p></div>
        @endforeach
    </div>
@endif
<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="table-head"><tr>@foreach ($result['columns'] as $c)<th class="px-4 py-3 text-start">{{ $c }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-line">
            @forelse ($result['rows'] as $row)
                <tr>@foreach ($row as $cell)<td class="px-4 py-2 {{ is_numeric($cell) ? 'tabular-nums' : '' }}">{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($result['columns']) }}" class="px-4 py-10 text-center text-ink-subtle">{{ __('reports.no_rows') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
