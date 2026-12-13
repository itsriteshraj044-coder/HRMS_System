<x-layouts.platform :title="__('system.title')">
    <x-ui.page-header :title="__('system.title')" :subtitle="__('system.subtitle')" />

    <section class="card overflow-x-auto" aria-labelledby="hc-h">
        <h2 id="hc-h" class="p-4 font-semibold">{{ __('system.health') }}</h2>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-line">
                @foreach ($checks as $c)
                    <tr>
                        <td class="w-24 px-4 py-2"><span class="badge {{ $c['status'] === 'ok' ? 'bg-success/10 text-success' : ($c['status'] === 'warn' ? 'bg-warning/10 text-warning' : 'bg-danger/10 text-danger') }}">{{ __('system.status.'.$c['status']) }}</span></td>
                        <td class="px-4 py-2 font-medium">{{ __('system.checks.'.$c['key']) }}</td>
                        <td class="px-4 py-2 text-ink-muted">{{ $c['detail'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="px-4 pb-4 text-xs text-ink-subtle">{{ __('system.doctor_hint') }}</p>
    </section>

    @if ($canBackup)
        <section class="card" aria-labelledby="bk-h">
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                    <h2 id="bk-h" class="font-semibold">{{ __('system.backups') }}</h2>
                    <p class="text-xs text-ink-subtle">{{ __('system.backups_help', ['days' => $retention]) }}</p>
                </div>
                <form method="POST" action="{{ route('platform.system.backups.store') }}">@csrf<button class="btn-primary">{{ __('system.backup_now') }}</button></form>
            </div>
            <ul class="divide-y divide-line border-t border-line">
                @forelse ($backups as $b)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-2 text-sm">
                        <span><span class="font-mono text-xs">{{ $b['name'] }}</span>
                            <span class="block text-xs text-ink-subtle">{{ __('system.types.'.$b['type']) }} · {{ number_format($b['size'] / 1048576, 2) }} MB · {{ $b['created_at']->diffForHumans() }}</span></span>
                        <span class="flex items-center gap-3">
                            <a href="{{ route('platform.system.backups.download', $b['name']) }}" class="text-brand hover:underline">{{ __('common.download') }}</a>
                            <form method="POST" action="{{ route('platform.system.backups.destroy', $b['name']) }}">@csrf @method('DELETE')<button class="text-danger hover:underline">{{ __('common.delete') }}</button></form>
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-ink-subtle">{{ __('system.no_backups') }}</li>
                @endforelse
            </ul>
            <p class="p-4 text-xs text-ink-subtle">{{ __('system.restore_hint') }}</p>
        </section>
    @endif
</x-layouts.platform>
