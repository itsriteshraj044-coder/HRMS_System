@php
    $days = collect(range(0, 6))->map(fn ($d) => $week->copy()->addDays($d));
    $initial = $rows ?: [['project_id' => null, 'task_id' => null, 'description' => null, 'hours' => array_fill(0, 7, '')]];
    $taskOptions = $tasks->map(fn ($t) => ['id' => $t->id, 'project_id' => $t->project_id, 'title' => $t->title])->values();
@endphp
<x-layouts.tenant :title="__('timesheets.title')">
    <x-ui.page-header :title="__('timesheets.title')" :subtitle="__('timesheets.week_of', ['date' => $week->toFormattedDateString()])">
        <x-slot:actions>
            <a href="?week={{ $week->copy()->subWeek()->toDateString() }}" class="btn-secondary" aria-label="{{ __('timesheets.previous') }}">←</a>
            <a href="?" class="btn-secondary">{{ __('timesheets.this_week') }}</a>
            <a href="?week={{ $week->copy()->addWeek()->toDateString() }}" class="btn-secondary" aria-label="{{ __('timesheets.next') }}">→</a>
            @include('partials.claim-status', ['status' => $sheet->exists ? $sheet->status : 'draft', 'label' => $sheet->exists ? __('timesheets.statuses.'.$sheet->status) : __('timesheets.not_started')])
        </x-slot:actions>
    </x-ui.page-header>

    @if ($sheet->status === 'rejected' && $sheet->decision_note)
        <p class="card border-danger/40 bg-danger/5 p-4 text-sm">{{ __('timesheets.rejected_note', ['note' => $sheet->decision_note]) }}</p>
    @endif
    @unless ($editable)
        <p class="card p-4 text-sm text-ink-muted">{{ __('timesheets.locked', ['status' => mb_strtolower(__('timesheets.statuses.'.$sheet->status))]) }}</p>
    @endunless

    <form method="POST" action="{{ route('tenant.timesheets.save') }}" class="card overflow-x-auto p-4" novalidate
          x-data="{
              rows: @js($initial),
              tasks: @js($taskOptions),
              parse(v) { v = String(v || '').trim(); if (!v) return 0; let m = v.match(/^(\d{1,2}):([0-5]\d)$/); if (m) return +m[1] * 60 + +m[2]; m = v.match(/^(\d{1,4})m$/i); if (m) return +m[1]; v = parseFloat(v.replace(',', '.')); return isNaN(v) ? 0 : Math.round(v * 60) },
              fmt(min) { return Math.floor(min / 60) + ':' + String(min % 60).padStart(2, '0') },
              dayTotal(d) { return this.fmt(this.rows.reduce((s, r) => s + this.parse(r.hours[d]), 0)) },
              rowTotal(r) { return this.fmt(r.hours.reduce((s, h) => s + this.parse(h), 0)) },
              grand() { return this.fmt(this.rows.reduce((s, r) => s + r.hours.reduce((a, h) => a + this.parse(h), 0), 0)) },
              add() { this.rows.push({ project_id: null, task_id: null, description: '', hours: ['', '', '', '', '', '', ''] }) },
              remove(i) { this.rows.splice(i, 1); if (!this.rows.length) this.add() },
              tasksFor(p) { return this.tasks.filter(t => String(t.project_id) === String(p)) },
          }">@csrf
        <input type="hidden" name="week" value="{{ $week->toDateString() }}">
        <p class="mb-3 text-xs text-ink-subtle">{{ __('timesheets.help') }}</p>
        <table class="w-full min-w-[56rem] text-sm">
            <thead>
                <tr class="text-xs text-ink-muted">
                    <th class="px-1 py-2 text-start font-medium">{{ __('timesheets.project') }}</th>
                    <th class="px-1 py-2 text-start font-medium">{{ __('timesheets.task') }}</th>
                    <th class="px-1 py-2 text-start font-medium">{{ __('timesheets.description') }}</th>
                    @foreach ($days as $d)
                        <th class="w-16 px-1 py-2 text-center font-medium {{ $d->isWeekend() ? 'text-ink-subtle' : '' }}">{{ $d->isoFormat('ddd') }}<br>{{ $d->format('d') }}</th>
                    @endforeach
                    <th class="w-16 px-1 py-2 text-end font-medium">{{ __('timesheets.total') }}</th>
                    <th class="w-8"></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(row, i) in rows" :key="i">
                    <tr class="border-t border-line">
                        <td class="px-1 py-1.5">
                            <select :name="`rows[${i}][project_id]`" x-model="row.project_id" class="field" aria-label="{{ __('timesheets.project') }}" @disabled(! $editable)>
                                <option value="">{{ __('timesheets.no_project') }}</option>
                                @foreach ($projects as $p)<option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>@endforeach
                            </select>
                        </td>
                        <td class="px-1 py-1.5">
                            <select :name="`rows[${i}][task_id]`" x-model="row.task_id" class="field" aria-label="{{ __('timesheets.task') }}" @disabled(! $editable)>
                                <option value="">{{ __('timesheets.no_task') }}</option>
                                <template x-for="t in tasksFor(row.project_id)" :key="t.id"><option :value="t.id" x-text="t.title" :selected="String(t.id) === String(row.task_id)"></option></template>
                            </select>
                        </td>
                        <td class="px-1 py-1.5"><input :name="`rows[${i}][description]`" x-model="row.description" class="field" aria-label="{{ __('timesheets.description') }}" @disabled(! $editable)></td>
                        <template x-for="d in [0,1,2,3,4,5,6]" :key="d">
                            <td class="px-1 py-1.5"><input :name="`rows[${i}][hours][${d}]`" x-model="row.hours[d]" inputmode="decimal" maxlength="6" class="field px-2 text-center tabular-nums" :aria-label="`{{ __('timesheets.hours') }} ${d + 1}`" @disabled(! $editable)></td>
                        </template>
                        <td class="px-1 py-1.5 text-end tabular-nums" x-text="rowTotal(row)"></td>
                        <td class="px-1 py-1.5">@if ($editable)<button type="button" class="text-danger" x-on:click="remove(i)" aria-label="{{ __('timesheets.remove_row') }}">×</button>@endif</td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr class="border-t border-line font-semibold">
                    <td colspan="3" class="px-1 py-2">{{ __('timesheets.total') }}</td>
                    <template x-for="d in [0,1,2,3,4,5,6]" :key="d"><td class="px-1 py-2 text-center tabular-nums" x-text="dayTotal(d)"></td></template>
                    <td class="px-1 py-2 text-end tabular-nums" x-text="grand()"></td><td></td>
                </tr>
            </tfoot>
        </table>
        @if ($errors->any())
            <ul class="mt-3 space-y-1 text-sm text-danger">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        @endif
        @if ($editable)
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="btn-secondary" x-on:click="add()"><i data-lucide="plus" class="size-4"></i>{{ __('timesheets.add_row') }}</button>
                <span class="flex-1"></span>
                <button class="btn-secondary">{{ __('timesheets.save') }}</button>
                <button name="submit" value="1" class="btn-primary">{{ __('timesheets.submit') }}</button>
            </div>
        @endif
    </form>

    @if ($recent->isNotEmpty())
        <section class="card p-6" aria-labelledby="rec-h">
            <h2 id="rec-h" class="font-semibold">{{ __('timesheets.recent') }}</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                @foreach ($recent as $r)
                    <li class="flex items-center justify-between py-2">
                        <a href="?week={{ $r->week_start->toDateString() }}" class="text-brand hover:underline">{{ __('timesheets.week_of', ['date' => $r->week_start->toFormattedDateString()]) }}</a>
                        <span class="flex items-center gap-3"><span class="tabular-nums">{{ \App\Services\Work\TimesheetService::formatMinutes($r->total_minutes) }}</span>
                            @include('partials.claim-status', ['status' => $r->status, 'label' => __('timesheets.statuses.'.$r->status)])</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.tenant>
