<x-layouts.tenant :title="__('helpdesk.categories')">
    <x-ui.page-header :title="__('helpdesk.categories')" :subtitle="__('helpdesk.sla_help')">
        <x-slot:actions><a href="{{ route('tenant.helpdesk.index') }}" class="btn-secondary">{{ __('helpdesk.queue') }}</a></x-slot:actions>
    </x-ui.page-header>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($categories as $c)
                <form method="POST" action="{{ route('tenant.helpdesk.categories.update', $c->id) }}" class="card grid gap-3 p-4 sm:grid-cols-5 sm:items-end" novalidate>@csrf @method('PUT')
                    <div class="sm:col-span-2"><x-ui.input name="name" :id="'n-'.$c->id" :label="__('helpdesk.category_name')" :value="$c->name" required /></div>
                    <x-ui.input name="sla_hours" :id="'s-'.$c->id" type="number" min="1" :label="__('helpdesk.sla_hours')" :value="$c->sla_hours" required />
                    <x-ui.select name="default_assignee_user_id" :id="'a-'.$c->id" :label="__('helpdesk.default_assignee')" :options="$agents" :value="$c->default_assignee_user_id" :placeholder="__('helpdesk.unassigned')" />
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) class="accent-[var(--brand-primary)]"> {{ __('helpdesk.active') }}</label>
                        <button class="btn-secondary px-3 py-1.5 text-xs">{{ __('common.save') }}</button>
                    </div>
                </form>
            @empty
                <p class="card p-10 text-center text-sm text-ink-subtle">—</p>
            @endforelse
        </div>
        <section class="card h-fit p-6">
            <h2 class="font-semibold">{{ __('helpdesk.categories') }}</h2>
            <form method="POST" action="{{ route('tenant.helpdesk.categories.store') }}" class="mt-4 space-y-3" novalidate>@csrf
                <x-ui.input name="name" :label="__('helpdesk.category_name')" required />
                <x-ui.input name="sla_hours" type="number" min="1" value="48" :label="__('helpdesk.sla_hours')" required />
                <x-ui.select name="default_assignee_user_id" :label="__('helpdesk.default_assignee')" :options="$agents" :placeholder="__('helpdesk.unassigned')" />
                <button class="btn-primary w-full">{{ __('common.save') }}</button>
            </form>
        </section>
    </div>
</x-layouts.tenant>
