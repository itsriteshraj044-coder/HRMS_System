<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantSetting;
use App\Models\UserPreference;
use App\Services\Audit\AuditLogger;
use App\Support\Dashboard\Widgets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dashboard builder: each member chooses which widgets show, their order
 * (drag and drop, or the arrow buttons without JavaScript) and their width.
 * Admins with company.settings.manage can publish their layout as the
 * workspace default for members who have not customised theirs.
 */
class DashboardPreferenceController extends Controller
{
    public function edit(Request $request): View
    {
        $layout = Widgets::layout($request->user());
        $available = collect(Widgets::resolve($request, false))->pluck('key')->all();

        return view('tenant.dashboard-customize', ['available' => $available, 'hidden' => $layout['hidden'], 'sizes' => $layout['sizes'],
            'source' => $layout['source'], 'order' => Widgets::ordered($available, $layout['order']), 'canPublish' => Gate::allows('company.settings.manage')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $known = array_keys(Widgets::registered());
        $v = $request->validate([
            'order' => ['nullable', 'array'], 'order.*' => ['string'], 'visible' => ['nullable', 'array'], 'visible.*' => ['string'],
            'sizes' => ['nullable', 'array'], 'sizes.*' => [Rule::in(Widgets::SIZES)], 'scope' => ['nullable', Rule::in(['me', 'workspace', 'reset'])],
        ]);
        $user = $request->user();
        if (($v['scope'] ?? 'me') === 'reset') {
            UserPreference::query()->where('user_id', $user->id)->where('key', 'dashboard.layout')->delete();

            return redirect()->route('tenant.dashboard.customize')->with('status', __('dashboard.layout_reset'));
        }
        $order = array_values(array_intersect($v['order'] ?? [], $known));
        $visible = array_values(array_intersect($v['visible'] ?? [], $known));
        $move = $request->input('move');
        if (is_string($move) && str_contains($move, ':')) {
            [$key, $dir] = explode(':', $move, 2);
            $i = array_search($key, $order, true);
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($i !== false && isset($order[$j])) {
                [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            }
        }
        $sizes = array_intersect_key(array_filter((array) ($v['sizes'] ?? []), fn ($s) => $s !== 'normal'), array_flip($known));
        $value = ['order' => $order, 'hidden' => array_values(array_diff($order, $visible)), 'sizes' => $sizes];

        if (($v['scope'] ?? 'me') === 'workspace') {
            abort_unless(Gate::allows('company.settings.manage'), 403);
            $row = TenantSetting::query()->firstOrNew(['group' => 'dashboard', 'key' => 'default_layout']);
            $row->value = $value;
            $row->save();
            app(AuditLogger::class)->log('dashboard.default_published', null, new: ['widgets' => count($visible)]);

            return back()->with('status', __('dashboard.layout_published'));
        }
        UserPreference::query()->updateOrCreate(['user_id' => $user->id, 'key' => 'dashboard.layout'], ['value' => $value]);

        return $request->filled('move') ? back() : redirect()->route('tenant.dashboard')->with('status', __('dashboard.layout_saved'));
    }
}
