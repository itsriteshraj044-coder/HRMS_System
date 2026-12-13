<x-layouts.tenant :title="$form->title">
    <x-ui.page-header :title="$form->title" :subtitle="$form->description">
        <x-slot:actions><a href="{{ route('tenant.forms.index') }}" class="btn-secondary">{{ __('forms.title') }}</a></x-slot:actions>
    </x-ui.page-header>
    @if ($me && $form->status === 'published')
        <form method="POST" action="{{ route('tenant.forms.submit', $form) }}" class="card max-w-2xl space-y-4 p-6" novalidate>@csrf
            @foreach ($form->fields as $f)
                @php $name = 'answers['.$f['key'].']'; @endphp
                @switch($f['type'])
                    @case('textarea')<x-ui.textarea :name="$name" :label="$f['label']" :required="$f['required'] ?? false" rows="4" />@break
                    @case('select')<x-ui.select :name="$name" :label="$f['label']" :options="array_combine($f['options'] ?? [], $f['options'] ?? [])" placeholder="—" :required="$f['required'] ?? false" />@break
                    @case('checkbox')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $name }}" value="1" @checked(old('answers.'.$f['key'])) class="accent-[var(--brand-primary)]"> {{ $f['label'] }}</label>@break
                    @default<x-ui.input :name="$name" :type="$f['type'] === 'number' ? 'text' : $f['type']" :inputmode="$f['type'] === 'number' ? 'decimal' : null" :label="$f['label']" :required="$f['required'] ?? false" />
                @endswitch
            @endforeach
            @error('answers')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            <button class="btn-primary">{{ __('forms.submit') }}</button>
        </form>
    @else
        <p class="card p-10 text-center text-sm text-ink-subtle">{{ __('forms.statuses.'.$form->status) }}</p>
    @endif
</x-layouts.tenant>
