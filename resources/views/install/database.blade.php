<x-layouts.install :title="__('install.database')" :step="2">
    <p class="text-sm text-ink-muted">{{ __('install.db_help') }}</p>
    <form method="POST" action="{{ route('install.database.save') }}" class="card space-y-4 p-6" novalidate>@csrf
        <x-ui.select name="driver" :label="__('install.fields.driver')" :options="['mysql' => 'MySQL', 'mariadb' => 'MariaDB']" value="mysql" />
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2"><x-ui.input name="host" :label="__('install.fields.host')" value="localhost" required /></div>
            <x-ui.input name="port" type="number" :label="__('install.fields.port')" value="3306" />
        </div>
        <x-ui.input name="database" :label="__('install.fields.database')" required />
        <x-ui.input name="username" :label="__('install.fields.username')" autocomplete="off" required />
        <x-ui.input name="password" type="password" :label="__('install.fields.password')" autocomplete="new-password" />
        <p class="text-xs text-ink-subtle">{{ __('install.db_note') }}</p>
        <button class="btn-primary">{{ __('install.db_submit') }}</button>
    </form>
</x-layouts.install>
