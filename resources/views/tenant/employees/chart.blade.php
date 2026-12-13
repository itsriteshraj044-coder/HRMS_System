<x-layouts.tenant :title="__('employees.chart.title')">
    <x-ui.page-header :title="__('employees.chart.title')" :subtitle="__('employees.chart.subtitle', ['count' => $total])" />

    @php
        $render = function ($managerId, $depth = 0) use (&$render, $byManager) {
            $nodes = $byManager->get($managerId, collect());
            if ($nodes->isEmpty() || $depth > 25) {
                return '';
            }
            $html = '<ul class="'.($depth === 0 ? 'space-y-3' : 'mt-3 space-y-3 border-s border-line ps-6').'" role="'.($depth === 0 ? 'tree' : 'group').'">';
            foreach ($nodes as $e) {
                $avatar = view('partials.employee-avatar', ['employee' => $e, 'size' => 'size-8'])->render();
                $html .= '<li role="treeitem"><a href="'.e(route('tenant.employees.show', $e)).'" class="inline-flex items-center gap-3 rounded-lg border border-line bg-surface-raised px-3 py-2 hover:border-brand">'
                    .$avatar.'<span><span class="block text-sm font-medium">'.e($e->display_name).'</span><span class="block text-xs text-ink-subtle">'.e($e->designation?->name ?? '').'</span></span></a>'
                    .$render($e->id, $depth + 1).'</li>';
            }

            return $html.'</ul>';
        };
    @endphp

    <div class="card overflow-x-auto p-6">
        @if ($total === 0)
            <p class="text-sm text-ink-subtle">{{ __('employees.chart.empty') }}</p>
        @else
            {!! $render(0) !!}
        @endif
    </div>
</x-layouts.tenant>
