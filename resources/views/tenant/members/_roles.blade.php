<fieldset>
    <legend class="text-sm font-medium">{{ __('users.roles') }}</legend>
    <p class="mt-1 text-xs text-ink-subtle">{{ __('users.roles_help') }}</p>
    <div class="mt-3 grid gap-2 sm:grid-cols-2">
        @foreach ($roles as $role)
            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line p-3 hover:bg-surface-sunken has-[:checked]:border-brand has-[:checked]:bg-brand/5">
                <input type="checkbox" name="roles[]" value="{{ $role->id }}" class="mt-0.5 size-4 accent-[var(--brand-primary)]"
                       @checked(in_array($role->id, array_map('intval', (array) $selected), true))>
                <span>
                    <span class="block text-sm font-medium">{{ $role->name }}</span>
                    @if ($role->description)
                        <span class="block text-xs text-ink-subtle">{{ $role->description }}</span>
                    @endif
                </span>
            </label>
        @endforeach
    </div>
    @error('roles') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
</fieldset>
