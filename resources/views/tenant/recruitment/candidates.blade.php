<x-layouts.tenant :title="__('recruitment.candidates')">
    <x-ui.page-header :title="__('recruitment.candidates')">
        <x-slot:actions><a href="{{ route('tenant.recruitment.index') }}" class="btn-secondary">{{ __('recruitment.title') }}</a></x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <form method="GET" class="flex gap-2" role="search">
                <label for="q" class="sr-only">{{ __('recruitment.search') }}</label>
                <input id="q" name="q" value="{{ $q }}" placeholder="{{ __('recruitment.search') }}" class="field">
                <button class="btn-secondary">{{ __('common.search') }}</button>
            </form>
            <div class="card overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="table-head"><tr><th class="px-4 py-3 text-start">{{ __('recruitment.first_name') }}</th><th class="px-4 py-3 text-start">{{ __('recruitment.source') }}</th><th class="px-4 py-3 text-end">{{ __('recruitment.applications') }}</th><th class="px-4 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($candidates as $c)
                            <tr>
                                <td class="px-4 py-3"><p class="font-medium">{{ $c->fullName() }}</p><p class="text-xs text-ink-subtle">{{ $c->email }}{{ $c->phone ? ' · '.$c->phone : '' }}</p></td>
                                <td class="px-4 py-3">{{ __('recruitment.sources.'.$c->source) }}</td>
                                <td class="px-4 py-3 text-end tabular-nums">
                                    @foreach ($c->applications->take(3) as $a)
                                        <a href="{{ route('tenant.recruitment.applications.show', $a) }}" class="block text-brand hover:underline">{{ $a->opening->title }} · {{ __('recruitment.stages.'.$a->stage) }}</a>
                                    @endforeach
                                </td>
                                <td class="px-4 py-3 text-end">@if ($c->resume_path)<a href="{{ route('tenant.recruitment.resume', $c) }}" class="text-brand hover:underline">{{ __('recruitment.download_resume') }}</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-10 text-center text-ink-subtle">{{ __('recruitment.no_candidates') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $candidates->links() }}
        </div>

        @can('recruitment.manage')
            <section class="card h-fit p-6">
                <h2 class="font-semibold">{{ __('recruitment.add_candidate') }}</h2>
                @if ($openings->isEmpty())
                    <p class="mt-3 text-sm text-ink-subtle">{{ __('recruitment.empty') }}</p>
                @else
                    <form method="POST" action="{{ route('tenant.recruitment.candidates.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" novalidate>@csrf
                        <x-ui.select name="job_opening_id" :label="__('recruitment.opening')" :options="$openings" required />
                        <x-ui.input name="first_name" :label="__('recruitment.first_name')" required />
                        <x-ui.input name="last_name" :label="__('recruitment.last_name')" />
                        <x-ui.input name="email" type="email" :label="__('recruitment.email')" required />
                        <x-ui.input name="phone" type="tel" :label="__('recruitment.phone')" />
                        <x-ui.select name="source" :label="__('recruitment.source')" :options="collect(__('recruitment.sources'))->except('career_page')->all()" value="referral" required />
                        <div>
                            <label for="f-resume" class="label">{{ __('recruitment.resume') }}</label>
                            <input id="f-resume" type="file" name="resume" accept=".pdf,.doc,.docx" class="field py-1.5">
                            @error('resume')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <button class="btn-primary w-full">{{ __('recruitment.add_candidate') }}</button>
                    </form>
                @endif
            </section>
        @endcan
    </div>
</x-layouts.tenant>
