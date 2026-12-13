<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\SupportAccessGrant;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Company-wide security policy (currently: mandatory MFA for all members). */
class SecuritySettingsController extends Controller
{
    public function __construct(
        private readonly TenantSettings $settings,
        private readonly TenantContext $context,
    ) {}

    public function edit(): View
    {
        return view('tenant.settings.security', [
            'requireMfa' => $this->settings->requiresMfa($this->context->get()),
            // Tenant-scoped automatically; platform staff shown by name so the company knows who asks.
            'grants' => SupportAccessGrant::query()
                ->with(['platformAdmin:id,name,email', 'decidedBy:id,name'])
                ->latest('id')
                ->limit(20)
                ->get(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->context->get();
        $data = $request->validate(['require_mfa' => ['nullable', 'boolean']]);
        $new = (bool) ($data['require_mfa'] ?? false);
        $old = $this->settings->requiresMfa($tenant);

        $this->settings->put($tenant, 'security', 'require_mfa', $new);
        $audit->log('company.security_policy_updated', $tenant, tenant: $tenant, old: ['require_mfa' => $old], new: ['require_mfa' => $new]);

        return back()->with('status', __('settings.saved'));
    }
}
