<x-layouts.platform :title="__('staff.title')">
    <x-ui.page-header :title="__('staff.title')" :subtitle="__('staff.subtitle')" />
    @error('staff') <div role="alert" class="rounded-lg border border-danger/20 bg-danger/5 px-4 py-3 text-sm text-danger">{{ $message }}</div> @enderror

    @php $me = auth('platform')->user(); $canManage = $me->can('platform_admins.manage'); @endphp
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-line bg-surface-sunken/60 text-xs uppercase tracking-wide text-ink-subtle">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('staff.name') }}</th>
                            <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('staff.role') }}</th>
                            <th scope="col" class="hidden px-4 py-3 text-start font-medium md:table-cell">{{ __('staff.mfa') }}</th>
                            <th scope="col" class="px-4 py-3 text-start font-medium">{{ __('staff.status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($admins as $a)
                            @php $self = $a->is($me); @endphp
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <p class="font-medium">{{ $a->name }} @if ($self)<span class="badge bg-brand/10 text-brand">{{ __('staff.you') }}</span>@endif</p>
                                    <p class="text-xs text-ink-subtle">{{ $a->email }} · {{ __('staff.last_sign_in') }}: {{ $a->last_login_at?->diffForHumans() ?? __('staff.never') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($canManage && ! $self)
                                        <form method="POST" action="{{ route('platform.staff.role', $a) }}" class="flex gap-2">
                                            @csrf @method('PUT')
                                            <label for="role-{{ $a->id }}" class="sr-only">{{ __('staff.role') }}</label>
                                            <select id="role-{{ $a->id }}" name="role" class="field py-1.5 text-xs">
                                                @foreach ($roles as $r)<option value="{{ $r->key }}" @selected($a->roles->contains('key', $r->key))>{{ $r->name }}</option>@endforeach
                                            </select>
                                            <button class="btn-secondary px-2.5 py-1.5 text-xs">{{ __('staff.change_role') }}</button>
                                        </form>
                                    @else
                                        {{ $a->roles->pluck('name')->implode(', ') }}
                                    @endif
                                </td>
                                <td class="hidden px-4 py-3 md:table-cell">{!! $a->mfa_enabled_at ? '<i data-lucide="shield-check" class="size-4 text-success"></i>' : '<span class="text-ink-subtle">—</span>' !!}</td>
                                <td class="px-4 py-3">
                                    <span class="badge {{ $a->is_active ? 'bg-success/10 text-success' : 'bg-warning/10 text-warning' }}">{{ $a->is_active ? __('staff.active') : __('staff.inactive') }}</span>
                                    @if ($canManage && ! $self)
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            @if ($a->is_active)
                                                <form method="POST" action="{{ route('platform.staff.deactivate', $a) }}">@csrf<button class="text-xs text-danger hover:underline">{{ __('staff.deactivate') }}</button></form>
                                            @else
                                                <form method="POST" action="{{ route('platform.staff.reactivate', $a) }}">@csrf<button class="text-xs text-brand hover:underline">{{ __('staff.reactivate') }}</button></form>
                                            @endif
                                            @unless ($a->last_login_at)
                                                <form method="POST" action="{{ route('platform.staff.resend', $a) }}">@csrf<button class="text-xs text-brand hover:underline">{{ __('staff.resend') }}</button></form>
                                            @endunless
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($canManage)
            <section class="card p-6">
                <h2 class="font-semibold">{{ __('staff.add') }}</h2>
                <p class="mt-1 text-xs text-ink-subtle">{{ __('staff.invite_help', ['minutes' => config('auth.passwords.platform_admins.expire')]) }}</p>
                <form method="POST" action="{{ route('platform.staff.store') }}" class="mt-4 space-y-4" novalidate>
                    @csrf
                    <x-ui.input name="name" :label="__('staff.name')" required />
                    <x-ui.input name="email" type="email" :label="__('staff.email')" required />
                    <div class="space-y-1.5">
                        <label for="role" class="block text-sm font-medium">{{ __('staff.role') }}</label>
                        <select id="role" name="role" class="field">
                            @foreach ($roles as $r)<option value="{{ $r->key }}" @selected($r->key === 'support_admin')>{{ $r->name }}</option>@endforeach
                        </select>
                    </div>
                    <button class="btn-primary">{{ __('staff.send') }}</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.platform>
