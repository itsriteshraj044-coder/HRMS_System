@php
    $title = $role ? ($readOnly ? __('roles.view_title', ['name' => $role->name]) : __('roles.edit_title', ['name' => $role->name])) : __('roles.create_title');
    $isOwner = $role && $role->is_system && $role->key === 'owner';
@endphp
<x-layouts.tenant :title="$title">
    <x-ui.page-header :title="$title" :subtitle="$role?->description">
        <x-slot:actions>
            <a href="{{ route('tenant.roles.index') }}" class="btn-secondary">{{ __('roles.back') }}</a>
            @if ($readOnly && ! $isOwner)
                @can('roles.manage')
                    <a href="{{ route('tenant.roles.edit', $role) }}" class="btn-primary"><i data-lucide="pencil" class="size-4"></i>{{ __('roles.edit') }}</a>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($isOwner)
        <p class="rounded-lg bg-brand/5 px-4 py-3 text-sm text-ink-muted">{{ __('roles.owner_note') }}</p>
    @elseif ($role?->is_system)
        <p class="rounded-lg bg-surface-sunken px-4 py-3 text-sm text-ink-muted">{{ __('roles.system_note') }}</p>
    @endif
    @error('role') <p class="text-sm text-danger">{{ $message }}</p> @enderror

    <form method="POST" action="{{ $role ? route('tenant.roles.update', $role) : route('tenant.roles.store') }}" class="space-y-6" novalidate>
        @csrf
        @if ($role) @method('PUT') @endif

        @unless ($readOnly)
            <section class="card grid gap-5 p-6 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('roles.name')" :value="$role?->name" required />
                <x-ui.input name="description" :label="__('roles.description')" :value="$role?->description" />
            </section>
        @endunless

        <section class="card overflow-hidden">
            <div class="border-b border-line p-6">
                <h2 class="font-semibold">{{ __('roles.matrix') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('roles.matrix_help') }}</p>
                @error('permissions') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @foreach ($groups as $group => $permissions)
                            <tr class="bg-surface-sunken/60">
                                <th colspan="2" scope="colgroup" class="px-6 py-2 text-start text-xs font-medium uppercase tracking-wide text-ink-subtle">
                                    {{ \Illuminate\Support\Facades\Lang::has('roles.groups.'.$group) ? __('roles.groups.'.$group) : \Illuminate\Support\Str::headline($group) }}
                                </th>
                            </tr>
                            @foreach ($permissions as $permission)
                                @php
                                    $isGranted = array_key_exists($permission->id, $granted);
                                    $checked = old("permissions.{$permission->id}.enabled", $isGranted);
                                    $scope = old("permissions.{$permission->id}.scope", $granted[$permission->id] ?? 'all');
                                @endphp
                                <tr x-data="{ on: {{ $checked ? 'true' : 'false' }} }">
                                    <td class="px-6 py-3">
                                        <label class="flex items-start gap-3 {{ $readOnly ? '' : 'cursor-pointer' }}">
                                            <input type="hidden" name="permissions[{{ $permission->id }}][enabled]" value="0" @disabled($readOnly)>
                                            <input type="checkbox" name="permissions[{{ $permission->id }}][enabled]" value="1" x-model="on"
                                                   class="mt-0.5 size-4 accent-[var(--brand-primary)]" @checked($checked) @disabled($readOnly)>
                                            <span>
                                                <span class="block font-medium">{{ $permission->label }}</span>
                                                <code class="text-xs text-ink-subtle">{{ $permission->key }}</code>
                                            </span>
                                        </label>
                                    </td>
                                    <td class="w-44 px-6 py-3 text-end">
                                        @if ($permission->supports_scope)
                                            <label class="sr-only" for="scope-{{ $permission->id }}">{{ __('roles.scope') }}</label>
                                            <select id="scope-{{ $permission->id }}" name="permissions[{{ $permission->id }}][scope]" class="field py-1.5 text-sm"
                                                    x-bind:disabled="!on" @disabled($readOnly)>
                                                @foreach ($scopes as $s)
                                                    <option value="{{ $s }}" @selected($scope === $s)>{{ __('roles.scopes.'.$s) }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @unless ($readOnly)
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ __('roles.save') }}</button>
                <a href="{{ $role ? route('tenant.roles.show', $role) : route('tenant.roles.index') }}" class="btn-secondary">{{ __('common.cancel') }}</a>
            </div>
        @endunless
    </form>

    @if ($readOnly && $role && ! $role->is_system)
        @can('roles.manage')
            <form method="POST" action="{{ route('tenant.roles.destroy', $role) }}" x-data x-on:submit="if (! confirm(@js(__('common.confirm_title')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <button type="submit" class="btn-secondary text-danger"><i data-lucide="trash-2" class="size-4"></i>{{ __('roles.delete') }}</button>
            </form>
        @endcan
    @endif
</x-layouts.tenant>
