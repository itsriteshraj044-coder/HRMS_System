<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\TenantMembership;
use App\Services\Modules\ModuleManager;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Workspace home. Shows only real data: the member's roles, the modules
 * licensed to the company (and whether they are live in this release),
 * member counts for administrators, and the member's own security status.
 * Module widgets come from Support\Dashboard\Widgets (registered per module).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $context, ModuleManager $modules): View
    {
        $tenant = $context->get();
        /** @var TenantMembership $membership */
        $membership = $request->attributes->get('hrms.membership');
        $membership->loadMissing('roles');

        $enabled = $modules->enabledKeys($tenant);
        $catalogue = $modules->catalogue()->only($enabled)->values();

        $memberCounts = Gate::allows('users.view')
            ? TenantMembership::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all()
            : null;

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'user' => $request->user(),
            'membership' => $membership,
            'modules' => $catalogue,
            'memberCounts' => $memberCounts,
            'widgets' => \App\Support\Dashboard\Widgets::resolve($request),
        ]);
    }
}
