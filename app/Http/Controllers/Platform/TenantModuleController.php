<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Modules\ModuleDependencyException;
use App\Services\Modules\ModuleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Per-tenant module entitlements. Disabling never deletes module data. */
class TenantModuleController extends Controller
{
    public function __construct(private readonly ModuleManager $modules) {}

    public function edit(Tenant $tenant): View
    {
        return view('platform.tenants.modules', [
            'tenant' => $tenant,
            'catalogue' => $this->modules->catalogue()->groupBy('category'),
            'enabled' => $this->modules->enabledKeys($tenant),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $catalogue = $this->modules->catalogue();
        $data = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', Rule::in($catalogue->keys()->all())],
            'cascade' => ['nullable', 'boolean'],
        ]);

        $wanted = array_values(array_unique(array_merge($data['modules'] ?? [], $catalogue->filter->is_core->keys()->all())));
        $current = $this->modules->enabledKeys($tenant);

        try {
            $enabled = $this->modules->enable($tenant, array_values(array_diff($wanted, $current)), withDependencies: true);
            $toDisable = array_values(array_diff($current, $wanted, $enabled));
            // Don't try to disable something the enable step just required as a dependency.
            $disabled = $toDisable === [] ? [] : $this->modules->disable($tenant, $toDisable, (bool) ($data['cascade'] ?? false));
        } catch (ModuleDependencyException $e) {
            throw ValidationException::withMessages(['modules' => $e->getMessage()]);
        }

        return back()->with('status', __('modules_ui.saved', ['enabled' => count($enabled), 'disabled' => count($disabled)]));
    }
}
