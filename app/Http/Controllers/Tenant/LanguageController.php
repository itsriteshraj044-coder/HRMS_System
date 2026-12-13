<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Each member picks their interface language (empty = workspace default). */
class LanguageController extends Controller
{
    public function edit(Request $request): View
    {
        return view('tenant.account.language', ['locales' => config('hrms.locales'), 'current' => $request->user()->locale]);
    }

    public function update(Request $request): RedirectResponse
    {
        $v = $request->validate(['locale' => ['nullable', Rule::in(array_keys((array) config('hrms.locales')))]]);
        $request->user()->forceFill(['locale' => $v['locale'] ?? null])->save();
        if (! empty($v['locale'])) {
            app()->setLocale($v['locale']);
        }

        return back()->with('status', __('portal.language_saved'));
    }
}
