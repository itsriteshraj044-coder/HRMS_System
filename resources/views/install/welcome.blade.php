<x-layouts.install :title="__('install.requirements')" :step="1">
    <p class="text-sm text-ink-muted">{{ __('install.intro') }}</p>
    <section class="card divide-y divide-line">
        @foreach ($checks as $c)
            <div class="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                <span>{{ $c['label'] }}</span>
                <span class="flex items-center gap-2 {{ $c['ok'] ? 'text-success' : ($c['label'] === 'PDO MySQL' ? 'text-warning' : 'text-danger') }}">
                    <span class="text-xs text-ink-subtle">{{ $c['detail'] }}</span>{{ $c['ok'] ? '✓' : '✗' }}
                </span>
            </div>
        @endforeach
    </section>
    @if ($ok)
        <a href="{{ route('install.database') }}" class="btn-primary">{{ __('install.continue') }}</a>
    @else
        <p class="card border-danger/40 bg-danger/5 p-4 text-sm text-danger">{{ __('install.requirements_failed') }}</p>
    @endif
</x-layouts.install>
