<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Services\Modules\ModuleManager;
use App\Services\Support\SupportAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportAccessController extends Controller
{
    public function __construct(private readonly SupportAccessService $support) {}

    public function store(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'duration_minutes' => ['required', 'integer', 'between:'.SupportAccessService::MIN_MINUTES.','.SupportAccessService::MAX_MINUTES],
        ]);
        $this->support->request($tenant, $request->user('platform'), $data['reason'], (int) $data['duration_minutes']);

        return back()->with('status', __('support.requested'));
    }

    /** Read-only support view; only with an ACTIVE, client-approved grant. */
    public function show(Request $request, Tenant $tenant, ModuleManager $modules): View
    {
        $grant = $this->support->activeGrant($tenant, $request->user('platform'));
        abort_if($grant === null, 403, __('support.errors.no_grant'));

        $this->support->recordView($grant, 'overview');

        return view('platform.tenants.support', [
            'tenant' => $tenant->load('branding'),
            'grant' => $grant,
            'members' => TenantMembership::query()->where('tenant_id', $tenant->id)->with(['user:id,name,email,last_login_at,mfa_enabled_at', 'roles:id,name'])->orderByDesc('is_owner')->get(),
            'roles' => Role::query()->where('tenant_id', $tenant->id)->withCount(['permissions', 'memberships'])->orderBy('name')->get(),
            'modules' => $modules->catalogue()->only($modules->enabledKeys($tenant))->values(),
            'activity' => AuditLog::query()->where('tenant_id', $tenant->id)->latest('id')->limit(30)->get(),
        ]);
    }

    public function destroy(Request $request, Tenant $tenant): RedirectResponse
    {
        $grant = $this->support->activeGrant($tenant, $request->user('platform'));
        abort_if($grant === null, 404);
        $this->support->revoke($grant);

        return redirect()->route('platform.tenants.show', $tenant)->with('status', __('support.revoked'));
    }
}
