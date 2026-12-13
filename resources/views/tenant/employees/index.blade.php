<x-layouts.tenant :title="__('employees.title')">
    <x-ui.page-header :title="__('employees.title')" :subtitle="__('employees.subtitle')">
        <x-slot:actions>
            @can('employees.export')<a href="{{ route('tenant.employees.export') }}" class="btn-secondary"><i data-lucide="file-down" class="size-4"></i>{{ __('employees.export') }}</a><a href="{{ route('tenant.employees.export', ['format' => 'xlsx']) }}" class="btn-secondary"><i data-lucide="file-down" class="size-4"></i>{{ __('employees.export_xlsx') }}</a>@endcan
            @can('employees.import')<a href="{{ route('tenant.employees.import') }}" class="btn-secondary"><i data-lucide="upload" class="size-4"></i>{{ __('employees.import') }}</a>@endcan
            @can('employees.create')<a href="{{ route('tenant.employees.create') }}" class="btn-primary"><i data-lucide="user-plus" class="size-4"></i>{{ __('employees.new') }}</a>@endcan
        </x-slot:actions>
    </x-ui.page-header>

    <form method="GET" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5" role="search">
        <label for="q" class="sr-only">{{ __('employees.search') }}</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('employees.search') }}" class="field lg:col-span-2">
        <label for="department" class="sr-only">{{ __('employees.fields.department_id') }}</label>
        <select id="department" name="department" class="field">
            <option value="">{{ __('employees.all_departments') }}</option>
            @foreach ($departments as $id => $name)<option value="{{ $id }}" @selected(($filters['department'] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select>
        <label for="branch" class="sr-only">{{ __('employees.fields.branch_id') }}</label>
        <select id="branch" name="branch" class="field">
            <option value="">{{ __('employees.all_branches') }}</option>
            @foreach ($branches as $id => $name)<option value="{{ $id }}" @selected(($filters['branch'] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select>
        <div class="flex gap-2">
            <label for="status" class="sr-only">{{ __('employees.fields.status') }}</label>
            <select id="status" name="status" class="field">
                @foreach (['current', 'exited', ...\App\Models\Employee::STATUSES] as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('employees.statuses.'.$s) }}</option>@endforeach
            </select>
            <button class="btn-secondary">{{ __('common.filter') }}</button>
        </div>
    </form>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="table-head"><tr>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('common.name') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('employees.fields.department_id') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium lg:table-cell">{{ __('employees.fields.reporting_manager_id') }}</th>
                    <th scope="col" class="hidden px-4 py-3 text-start font-medium sm:table-cell">{{ __('employees.fields.date_of_joining') }}</th>
                    <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('employees.fields.status') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse ($employees as $e)
                        <tr>
                            <td class="px-4 py-3">
                                <a href="{{ route('tenant.employees.show', $e) }}" class="flex items-center gap-3">
                                    @include('partials.employee-avatar', ['employee' => $e])
                                    <span><span class="block font-medium text-brand hover:underline">{{ $e->display_name }}</span>
                                        <span class="block text-xs text-ink-subtle">{{ $e->employee_code }} · {{ $e->designation?->name ?? '—' }}</span></span>
                                </a>
                            </td>
                            <td class="hidden px-4 py-3 md:table-cell">{{ $e->department?->name ?? '—' }}<p class="text-xs text-ink-subtle">{{ $e->branch?->name }}</p></td>
                            <td class="hidden px-4 py-3 lg:table-cell">{{ $e->manager?->display_name ?? '—' }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ $e->date_of_joining?->toDateString() }}</td>
                            <td class="px-4 py-3">@include('partials.employee-status', ['status' => $e->status])</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-ink-subtle">{{ __('employees.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $employees->links() }}
</x-layouts.tenant>
